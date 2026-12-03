<?php

namespace app\service;

use think\Cache;
use think\Db;

/**
 * 雷达图
 * 右一
 */
class Top1Service
{

    /**
     * 获取回收完整率评分（1-10分）
     * @return int
     */
    public static function getCompletionScore($params)
    {
        try {
//            // 一次性查询获取完成率
//            $result = Db::name('task')
//                ->field("
//                    COUNT(DISTINCT CASE WHEN root_task_id = 0 THEN id END) as total_chains,
//                    SUM(
//                        CASE WHEN root_task_id = 0 THEN
//                            CASE WHEN is_chain = 1 AND NOT EXISTS (
//                                SELECT 1 FROM sw_task t2
//                                WHERE t2.root_task_id = sw_task.id
//                                AND t2.is_chain != 1
//                            ) THEN 1 ELSE 0 END
//                        ELSE 0 END
//                    ) as completed_chains
//                ")
//                ->find();
//
//            $totalChains = (int)$result['total_chains'];
//            $completedChains = (int)$result['completed_chains'];
            // 构建SQL条件
            $whereConditions = [];
            $subQueryConditions = [];

            // 主查询条件
            if (isset($params['province_code']) && $params['province_code'] !== '') {
                $whereConditions[] = "t1.province_code = '" . addslashes($params['province_code']) . "'";
            }

            if (isset($params['role_id']) && $params['role_id']) {
                $whereConditions[] = "t1.dispatcher_role_id = " . intval($params['role_id']);
            }

            if (!empty($params['start_time']) && !empty($params['end_time'])) {
                $whereConditions[] = "t1.createtime BETWEEN " . intval($params['start_time']) . " AND " . intval($params['end_time']);
            }

            // 子查询条件
            if (isset($params['province_code']) && $params['province_code'] !== '') {
                $subQueryConditions[] = "AND t2.province_code = '" . addslashes($params['province_code']) . "'";
            }

            if (isset($params['role_id']) && $params['role_id']) {
                $subQueryConditions[] = "AND t2.dispatcher_role_id = " . intval($params['role_id']);
            }

            if (!empty($params['start_time']) && !empty($params['end_time'])) {
                $subQueryConditions[] = "AND t2.createtime BETWEEN " . intval($params['start_time']) . " AND " . intval($params['end_time']);
            }

            // 项目相关条件
            $projectJoin = "";
            $projectWhere = "";
            if (isset($params['category_id']) && $params['category_id'] ||
                isset($params['sub_category_id']) && $params['sub_category_id']) {

                $projectJoin = "INNER JOIN sw_project p ON t1.project_id = p.id";
                $projectConditions = [];

                if (isset($params['category_id']) && $params['category_id']) {
                    $projectConditions[] = "p.category_id = " . intval($params['category_id']);
                }

                if (isset($params['sub_category_id']) && $params['sub_category_id']) {
                    $projectConditions[] = "p.sub_category_id = " . intval($params['sub_category_id']);
                }

                if (!empty($projectConditions)) {
                    $projectWhere = "AND (" . implode(' AND ', $projectConditions) . ")";
                }

                // 子查询中也添加项目条件
                $subQueryConditions[] = "AND EXISTS (
                    SELECT 1 FROM sw_project p2 
                    WHERE p2.id = t2.project_id 
                    " . $projectWhere . "
                )";
            }

            // 权限控制：非超管只能查看自己关联的项目
            if (!empty($params['admin_id'])) {
                $projectJoin .= " INNER JOIN admin_project ap ON t1.project_id = ap.project_id and ap.admin_id = " . intval($params['admin_id']);
            }

            // 构建完整SQL
            $sql = "SELECT 
                COUNT(DISTINCT CASE WHEN t1.root_task_id = 0 THEN t1.id END) as total_chains,
                SUM(
                    CASE WHEN t1.root_task_id = 0 THEN 
                        CASE WHEN t1.is_chain = 1 AND NOT EXISTS (
                            SELECT 1 FROM sw_task t2 
                            WHERE t2.root_task_id = t1.id 
                            AND t2.is_chain != 1
                            " . implode(' ', $subQueryConditions) . "
                        ) THEN 1 ELSE 0 END
                    ELSE 0 END
                ) as completed_chains
            FROM sw_task t1
            " . $projectJoin;

            if (!empty($whereConditions)) {
                $sql .= " WHERE " . implode(' AND ', $whereConditions);
            }

            $result = Db::query($sql);
            $totalChains = (int)$result[0]['total_chains'] ?? 0;
            $completedChains = (int)$result[0]['completed_chains'] ?? 0;

            // 如果没有任务链，返回0分
            if ($totalChains === 0) {
                return 0;
            }

            // 计算完成率百分比
            $completionRate = ($completedChains / $totalChains) * 100;

            // 将百分比转换为1-10分
            return self::convertToScore($completionRate);

        } catch (\Exception $e) {
            // 记录错误日志
            \think\Log::error('计算完成率评分失败: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * 将完成率百分比转换为1-10分
     * @param float $percentage 完成率百分比
     * @return int 1-10分
     */
    private static function convertToScore($percentage)
    {
        // 确保百分比在0-100范围内
        $percentage = max(0, min(100, $percentage));

        // 将百分比转换为1-10分（四舍五入取整）
        $score = round(($percentage / 100) * 10);

        // 确保分数在1-10范围内（0%为0分，但其他情况至少1分）
        if ($score === 0 && $percentage > 0) {
            return 1;
        }

        return (int)$score;
    }

    /**
     * 获取回收数据上链次数评分（1-10分）
     * 统计所有 is_chain = 1 的任务数量（上链操作次数）
     */
    public static function getChainOperationScore($params)
    {
        try {
            // 1. 统计总上链次数（所有is_chain=1的任务数）
            $totalChainOperations = self::buildChainOperationScoreQuery($params, true)->count();
//            $totalChainOperations = Db::name('task')
//                ->where('is_chain', 1)
//                ->count();

            // 2. 为了计算占比，需要知道理论最大上链次数（总任务数）
//            $totalTasks = Db::name('task')->count();
            $totalTasks = self::buildChainOperationScoreQuery($params, false)->count();

            if ($totalTasks === 0) {
                return 0;
            }

            // 3. 计算上链操作占比
            $chainOperationRate = ($totalChainOperations / $totalTasks) * 100;

            // 4. 转换为1-10分
            return self::convertToScore($chainOperationRate);

        } catch (\Exception $e) {
            \think\Log::error('计算上链次数评分失败: ' . $e->getMessage());
            return 0;
        }
    }

    private static function buildChainOperationScoreQuery($params, $isChainOnly = false)
    {
        $query = Db::name('task');

        if ($isChainOnly) {
            $query->where('is_chain', 1);
        }

        // 添加基础条件
        if (isset($params['province_code']) && $params['province_code'] !== '') {
            $query->where('province_code', '=', $params['province_code']);
        }

        if (isset($params['role_id']) && $params['role_id']) {
            $query->where('collector_role_id', '=', intval($params['role_id']));
        }

        // 时间范围条件
        if (!empty($params['start_time']) && !empty($params['end_time'])) {
            $query->whereBetween('createtime', [
                intval($params['start_time']),
                intval($params['end_time'])
            ]);
        }

        // 项目相关条件
        $needProjectJoin = isset($params['category_id']) && $params['category_id'] ||
            isset($params['sub_category_id']) && $params['sub_category_id'];

        if ($needProjectJoin) {
            $query->alias('t')
                ->join('sw_project p', 't.project_id = p.id');

            if (isset($params['category_id']) && $params['category_id']) {
                $query->where('p.category_id', '=', intval($params['category_id']));
            }

            if (isset($params['sub_category_id']) && $params['sub_category_id']) {
                $query->where('p.sub_category_id', '=', intval($params['sub_category_id']));
            }
        }

        // 权限控制：非超管只能查看自己关联的项目
        if (!empty($params['admin_id'])) {
            $query->join('admin_project ap', 't.project_id = ap.project_id and ap.admin_id = ' . intval($params['admin_id']));
        }

        return $query;
    }

    /**
     * 获取回收链路采集节点数评分（1-10分）
     * 统计去重后的采集人员数量
     * "回收链路采集节点数"的统计逻辑如下：
     *
     * 核心含义
     * 统计整个回收体系中参与数据采集的节点（人员/岗位）数量，反映回收网络的覆盖范围和参与度
     * 具体解释
     * 1. 什么算作一个"采集节点"
     *  每个参与回收数据采集的唯一人员
     *  通过 collector_name 或 user_id 来标识
     *  同一个人员在多个任务中出现只算一次
     * 2. 统计对象
     *  统计所有参与过数据采集任务的人员
     *  包括：源头采集员、中转处理员、回收商操作员
     *  去重后的采集人员总数
     */
    public static function getCollectionNodeScore($params)
    {
        try {
            // 1. 获取总采集节点数（去重后的采集人员）
            $totalNodes = self::getTotalCollectionNodes($params);

            // 2. 获取评分（基于节点数量，需要设定一个基准值）
            return self::calculateNodeScore($totalNodes, $params);

        } catch (\Exception $e) {
            \think\Log::error('计算采集节点评分失败: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * 获取总采集节点数（去重后的采集人员）
     */
    public static function getTotalCollectionNodes($params)
    {
        // 方法1：按采集人员姓名统计（如果姓名可能重复，建议用方法2）
//        $nodesByName = Db::name('task')
//            ->where('collector_name', '<>', '')
//            ->distinct(true)
//            ->column('collector_name');
        $nodesByName = self::buildNodeQuery($params, 'collector_name')->column('collector_name');

        // 方法2：按采集人员ID统计（更准确）
//        $nodesById = Db::name('task')
//            ->where('user_id', '>', 0)
//            ->distinct(true)
//            ->column('user_id');
        $nodesById = self::buildNodeQuery($params, 'user_id')->column('user_id');

        // 返回数量较多的那个（避免有的记录只有name没有id或反之）
        return max(count($nodesByName), count($nodesById));
    }

    // 构建查询的公共方法
    private static function buildNodeQuery($params, $field)
    {
        $query = Db::name('task');

        if ($field === 'collector_name') {
            $query->where('collector_name', '<>', '');
        } else {
            $query->where('user_id', '>', 0);
        }

        $query->distinct(true);

        // 添加基础条件
        if (isset($params['province_code']) && $params['province_code'] !== '') {
            $query->where('province_code', '=', $params['province_code']);
        }

        if (isset($params['role_id']) && $params['role_id']) {
            $query->where('collector_role_id', '=', intval($params['role_id']));
        }

        // 时间范围条件
        if (!empty($params['start_time']) && !empty($params['end_time'])) {
            $query->whereBetween('createtime', [
                intval($params['start_time']),
                intval($params['end_time'])
            ]);
        }

        // 项目相关条件
        $needProjectJoin = isset($params['category_id']) && $params['category_id'] ||
            isset($params['sub_category_id']) && $params['sub_category_id'];

        if ($needProjectJoin) {
            $query->alias('t')
                ->join('sw_project p', 't.project_id = p.id');

            if (isset($params['category_id']) && $params['category_id']) {
                $query->where('p.category_id', '=', intval($params['category_id']));
            }

            if (isset($params['sub_category_id']) && $params['sub_category_id']) {
                $query->where('p.sub_category_id', '=', intval($params['sub_category_id']));
            }
        }

        return $query;
    }

    /**
     * 基于节点数量动态计算评分（1-10分）
     * 根据数据分布自动生成基准值
     */
    private static function calculateNodeScore($nodeCount, $params)
    {
        try {
            // 构建查询条件
            $whereConditions = [
                ['t.user_id', '>', 0]
            ];

            // 添加基础条件
            if (isset($params['province_code']) && $params['province_code'] !== '') {
                $whereConditions[] = ['t.province_code', '=', $params['province_code']];
            }

            if (isset($params['role_id']) && $params['role_id']) {
                $whereConditions[] = ['t.collector_role_id', '=', intval($params['role_id'])];
            }

            // 时间范围条件
            if (!empty($params['start_time']) && !empty($params['end_time'])) {
                $whereConditions[] = ['t.createtime', 'BETWEEN', [intval($params['start_time']), intval($params['end_time'])]];
            }
            // 1. 获取所有项目的节点数分布
            $query = Db::name('task')
                ->alias('t')
                ->join('sw_project p', 't.project_id = p.id')
                ->field('t.project_id, COUNT(DISTINCT t.user_id) as node_count')
                ->where($whereConditions)
                ->group('t.project_id')
                ->order('node_count DESC');
//                ->select();
            // 添加项目相关条件
            if (isset($params['category_id']) && $params['category_id']) {
                $query->where('p.category_id', '=', intval($params['category_id']));
            }

            if (isset($params['sub_category_id']) && $params['sub_category_id']) {
                $query->where('p.sub_category_id', '=', intval($params['sub_category_id']));
            }

            // 权限控制：非超管只能查看自己关联的项目
            if (!empty($params['admin_id'])) {
                $query->join('admin_project ap', 't.project_id = ap.project_id and ap.admin_id = ' . intval($params['admin_id']));
            }

            $nodeDistribution = $query->select();

            if (empty($nodeDistribution)) {
                return 0;
            }

            // 2. 提取所有项目的节点数
            $nodeCounts = array_column($nodeDistribution, 'node_count');
            $maxNodes = max($nodeCounts);
            $minNodes = min($nodeCounts);
            $avgNodes = array_sum($nodeCounts) / count($nodeCounts);

            // 3. 如果没有差异，所有项目节点数相同
            if ($maxNodes === $minNodes) {
                return $nodeCount > 0 ? 10 : 0;
            }

            // 4. 使用百分位数动态生成基准值
            sort($nodeCounts);
            $totalProjects = count($nodeCounts);

            // 计算不同百分位的节点数
            $percentiles = [
                90 => $nodeCounts[ceil($totalProjects * 0.9) - 1] ?? end($nodeCounts), // 90%分位
                75 => $nodeCounts[ceil($totalProjects * 0.75) - 1] ?? end($nodeCounts), // 75%分位
                50 => $nodeCounts[ceil($totalProjects * 0.5) - 1] ?? end($nodeCounts), // 中位数
                25 => $nodeCounts[ceil($totalProjects * 0.25) - 1] ?? $nodeCounts[0],  // 25%分位
                10 => $nodeCounts[ceil($totalProjects * 0.1) - 1] ?? $nodeCounts[0]    // 10%分位
            ];

            // 5. 根据节点数在分布中的位置计算评分
            if ($nodeCount >= $percentiles[90]) {
                return 10; // 顶级：超过90%的项目
            } elseif ($nodeCount >= $percentiles[75]) {
                return 9;  // 优秀：超过75%的项目
            } elseif ($nodeCount >= $percentiles[50]) {
                return 8;  // 良好：超过50%的项目（中位数以上）
            } elseif ($nodeCount >= $percentiles[25]) {
                return 7;  // 中等：超过25%的项目
            } elseif ($nodeCount >= $percentiles[10]) {
                return 6;  // 及格：超过10%的项目
            } elseif ($nodeCount > 0) {
                return 5;  // 有待提升：有节点但较少
            } else {
                return 0;  // 无节点
            }

        } catch (\Exception $e) {
            \think\Log::error('动态计算节点评分失败: ' . $e->getMessage());

            return 0;
        }
    }

    /**
     * 获取完整回收链上链时间评分（1-10分）
     * 时间越短评分越高
     *
     * 核心含义
     * 统计一个完整的回收链条从开始到全部环节完成区块链上链所需的总时间
     * 具体解释
     * 1. 什么是一个"完整回收链"
     *  从源头采集 → 中转处理 → 回收商处理的完整流程
     *  对应一个 root_task_id 下的所有关联任务
     *  所有环节的 is_chain = 1（已完成上链）
     * 2. 时间计算方式
     *  完整回收链上链时间 = 最后一个环节上链时间 - 第一个环节创建时间
     * 3. 业务场景示例
     * 项目：电子产品回收
     * ├── 任务1：源头采集（张三）
     * │  创建时间：2024-01-01 10:00
     * │  上链时间：2024-01-01 10:30
     * │
     * ├── 任务2：中转处理（李四）
     * │  创建时间：2024-01-01 11:00
     * │  上链时间：2024-01-01 11:45
     * │
     * └── 任务3：回收商（王五）
     *  创建时间：2024-01-01 14:00
     *  上链时间：2024-01-01 15:20
     *
     * → 完整上链时间 = 15:20 - 10:00 = 5小时20分钟
     *
     * 计算项目完整回收链上链时间评分（1-10分）
     */
    public static function getChainCompletionTimeScore($params)
    {
        try {
            // 查询最短时间
            $minTime = self::getMinChainTime($params);

            // 查询平均时间
            $avgTime = self::getAvgChainTime($params);

            // 如果有无效数据，返回0分
            if ($minTime <= 0 || $avgTime <= 0) {
                return 0;
            }

            // 计算评分
            return self::calculateFinalScore($minTime, $avgTime);

        } catch (\Exception $e) {
            \think\Log::error('回收链评分计算失败: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * 构建SQL条件
     */
    private static function buildChainTimeConditions($params)
    {
        $conditions = [
            'where' => [],
            'sub_query' => [],
            'project_join' => "",
            'project_where' => ""
        ];

        // 基础条件
        if (isset($params['province_code']) && $params['province_code'] !== '') {
            $conditions['where'][] = "t1.province_code = '" . addslashes($params['province_code']) . "'";
            $conditions['sub_query'][] = "t2.province_code = '" . addslashes($params['province_code']) . "'";
        }

        if (isset($params['role_id']) && $params['role_id']) {
            $conditions['where'][] = "t1.collector_role_id = " . intval($params['role_id']);
            $conditions['sub_query'][] = "t2.collector_role_id = " . intval($params['role_id']);
        }

        // 时间范围
        if (!empty($params['start_time']) && !empty($params['end_time'])) {
            $conditions['where'][] = "t1.createtime BETWEEN " . intval($params['start_time']) . " AND " . intval($params['end_time']);
            $conditions['sub_query'][] = "t2.createtime BETWEEN " . intval($params['start_time']) . " AND " . intval($params['end_time']);
        }

        // 项目条件
        if (isset($params['category_id']) && $params['category_id'] ||
            isset($params['sub_category_id']) && $params['sub_category_id']) {

            $conditions['project_join'] = "INNER JOIN sw_project p ON t1.project_id = p.id";
            $projectConditions = [];

            if (isset($params['category_id']) && $params['category_id']) {
                $projectConditions[] = "p.category_id = " . intval($params['category_id']);
            }

            if (isset($params['sub_category_id']) && $params['sub_category_id']) {
                $projectConditions[] = "p.sub_category_id = " . intval($params['sub_category_id']);
            }

            if (!empty($projectConditions)) {
                $conditions['project_where'] = "AND (" . implode(' AND ', $projectConditions) . ")";
            }

            $conditions['sub_query'][] = "AND EXISTS (
                SELECT 1 FROM sw_project p2 
                WHERE p2.id = t2.project_id 
                " . $conditions['project_where'] . "
            )";
        }

        return $conditions;
    }

    /**
     * 查询最短的完整回收链时间
     */
    private static function getMinChainTime($params)
    {
//        $sql = "
//            SELECT MIN(chain_time) as min_time FROM (
//                SELECT (t3.updatetime - t1.createtime) as chain_time
//                FROM sw_task t1
//                INNER JOIN sw_task t3 ON t1.root_task_id = t3.root_task_id
//                WHERE t1.type = 1 AND t1.is_chain = 1
//                AND t3.type = 3 AND t3.is_chain = 1
//                AND EXISTS (
//                    SELECT 1 FROM sw_task t2
//                    WHERE t2.root_task_id = t1.root_task_id
//                    AND t2.type = 2 AND t2.is_chain = 1
//                )
//                AND (t3.updatetime - t1.createtime) > 0
//            ) as valid_chains
//        ";

        $conditions = self::buildChainTimeConditions($params);

        $sql = "
            SELECT MIN(chain_time) as min_time FROM (
                SELECT (t3.updatetime - t1.createtime) as chain_time
                FROM sw_task t1
                INNER JOIN sw_task t3 ON t1.root_task_id = t3.root_task_id
                " . $conditions['project_join'] . "
                WHERE t1.type = 1 AND t1.is_chain = 1
                AND t3.type = 3 AND t3.is_chain = 1
                AND EXISTS (
                    SELECT 1 FROM sw_task t2 
                    WHERE t2.root_task_id = t1.root_task_id 
                    AND t2.type = 2 AND t2.is_chain = 1
                    " . (!empty($conditions['sub_query']) ? "AND " . implode(' AND ', $conditions['sub_query']) : "") . "
                )
                AND (t3.updatetime - t1.createtime) > 0
                " . (!empty($conditions['where']) ? "AND " . implode(' AND ', $conditions['where']) : "") . "
                " . $conditions['project_where'] . "
            ) as valid_chains
        ";

        $result = Db::query($sql);
        return $result && $result[0]['min_time'] ? (float)$result[0]['min_time'] : 0;
    }

    /**
     * 查询平均的完整回收链时间
     */
    private static function getAvgChainTime($params)
    {
//        $sql = "
//            SELECT AVG(chain_time) as avg_time FROM (
//                SELECT (t3.updatetime - t1.createtime) as chain_time
//                FROM sw_task t1
//                INNER JOIN sw_task t3 ON t1.root_task_id = t3.root_task_id
//                WHERE t1.type = 1 AND t1.is_chain = 1
//                AND t3.type = 3 AND t3.is_chain = 1
//                AND EXISTS (
//                    SELECT 1 FROM sw_task t2
//                    WHERE t2.root_task_id = t1.root_task_id
//                    AND t2.type = 2 AND t2.is_chain = 1
//                )
//                AND (t3.updatetime - t1.createtime) > 0
//            ) as valid_chains
//        ";
        $conditions = self::buildChainTimeConditions($params);

        $sql = "
            SELECT AVG(chain_time) as avg_time FROM (
                SELECT (t3.updatetime - t1.createtime) as chain_time
                FROM sw_task t1
                INNER JOIN sw_task t3 ON t1.root_task_id = t3.root_task_id
                " . $conditions['project_join'] . "
                WHERE t1.type = 1 AND t1.is_chain = 1
                AND t3.type = 3 AND t3.is_chain = 1
                AND EXISTS (
                    SELECT 1 FROM sw_task t2 
                    WHERE t2.root_task_id = t1.root_task_id 
                    AND t2.type = 2 AND t2.is_chain = 1
                    " . (!empty($conditions['sub_query']) ? "AND " . implode(' AND ', $conditions['sub_query']) : "") . "
                )
                AND (t3.updatetime - t1.createtime) > 0
                " . (!empty($conditions['where']) ? "AND " . implode(' AND ', $conditions['where']) : "") . "
                " . $conditions['project_where'] . "
            ) as valid_chains
        ";

        $result = Db::query($sql);
        return $result && $result[0]['avg_time'] ? (float)$result[0]['avg_time'] : 0;
    }

    /**
     * 计算最终评分（1-10分）
     * 最短时间越接近平均时间，评分越高
     */
    private static function calculateFinalScore($minTime, $avgTime)
    {
        $timeRatio = $minTime / $avgTime;
        $score = round(7 + ($timeRatio - 0.5) * 6);

        return max(1, min(10, (int)$score));
    }

    /**
     * 获取累计回收重量评分（1-10分）
     * 只需两次查询：已上链重量 vs 总重量
     * @return int 评分结果（1-10分）
     */
    public static function getSimpleWeightScore($params)
    {
        try {
            // 查询最大重量
            $maxWeight = self::getMaxWeight($params);

            // 查询平均重量
            $avgWeight = self::getAvgWeight($params);

            // 如果有无效数据，返回0分
            if ($maxWeight <= 0 || $avgWeight <= 0) {
                return 0;
            }

            // 计算评分
            return self::calculateFinalWeightScore($maxWeight, $avgWeight);

        } catch (\Exception $e) {
            \think\Log::error('回收重量评分计算失败: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * 构建SQL条件
     */
    private static function buildWeightConditions($params)
    {
        $conditions = [
            'where' => [],
            'sub_query' => [],
            'project_join' => "",
            'project_where' => ""
        ];

        // 基础条件
        if (isset($params['province_code']) && $params['province_code'] !== '') {
            $conditions['where'][] = "t1.province_code = '" . addslashes($params['province_code']) . "'";
            $conditions['where'][] = "t3.province_code = '" . addslashes($params['province_code']) . "'";
            $conditions['sub_query'][] = "t2.province_code = '" . addslashes($params['province_code']) . "'";
        }

        if (isset($params['role_id']) && $params['role_id']) {
            $conditions['where'][] = "t1.collector_role_id = " . intval($params['role_id']);
            $conditions['where'][] = "t3.collector_role_id = " . intval($params['role_id']);
            $conditions['sub_query'][] = "t2.collector_role_id = " . intval($params['role_id']);
        }

        // 时间范围条件
        if (!empty($params['start_time']) && !empty($params['end_time'])) {
            $conditions['where'][] = "t1.createtime BETWEEN " . intval($params['start_time']) . " AND " . intval($params['end_time']);
            $conditions['where'][] = "t3.createtime BETWEEN " . intval($params['start_time']) . " AND " . intval($params['end_time']);
            $conditions['sub_query'][] = "t2.createtime BETWEEN " . intval($params['start_time']) . " AND " . intval($params['end_time']);
        }

        // 项目相关条件
        if (isset($params['category_id']) && $params['category_id'] ||
            isset($params['sub_category_id']) && $params['sub_category_id']) {

            $conditions['project_join'] = "INNER JOIN sw_project p ON t1.project_id = p.id";
            $projectConditions = [];

            if (isset($params['category_id']) && $params['category_id']) {
                $projectConditions[] = "p.category_id = " . intval($params['category_id']);
            }

            if (isset($params['sub_category_id']) && $params['sub_category_id']) {
                $projectConditions[] = "p.sub_category_id = " . intval($params['sub_category_id']);
            }

            if (!empty($projectConditions)) {
                $conditions['project_where'] = "AND (" . implode(' AND ', $projectConditions) . ")";
            }

            $conditions['sub_query'][] = "AND EXISTS (
                SELECT 1 FROM sw_project p2 
                WHERE p2.id = t2.project_id 
                " . $conditions['project_where'] . "
            )";
        }

        return $conditions;
    }

    /**
     * 查询最大重量（取每个完整回收链最后一个任务的重量）
     */
    private static function getMaxWeight($params)
    {
//        $sql = "
//            SELECT MAX(t3.weight) as max_weight
//            FROM sw_task t1
//            INNER JOIN sw_task t3 ON t1.root_task_id = t3.root_task_id
//            WHERE  t1.type = 1 AND t1.is_chain = 1
//            AND t3.type = 3 AND t3.is_chain = 1
//            AND t3.weight > 0
//            AND EXISTS (
//                SELECT 1 FROM sw_task t2
//                WHERE t2.root_task_id = t1.root_task_id
//                AND t2.type = 2 AND t2.is_chain = 1
//            )
//        ";
        $conditions = self::buildWeightConditions($params);

        $sql = "
            SELECT MAX(t3.weight) as max_weight
            FROM sw_task t1
            INNER JOIN sw_task t3 ON t1.root_task_id = t3.root_task_id
            " . $conditions['project_join'] . "
            WHERE t1.type = 1 AND t1.is_chain = 1
            AND t3.type = 3 AND t3.is_chain = 1
            AND t3.weight > 0
            AND EXISTS (
                SELECT 1 FROM sw_task t2 
                WHERE t2.root_task_id = t1.root_task_id 
                AND t2.type = 2 AND t2.is_chain = 1
                " . (!empty($conditions['sub_query']) ? "AND " . implode(' AND ', $conditions['sub_query']) : "") . "
            )
            " . (!empty($conditions['where']) ? "AND " . implode(' AND ', $conditions['where']) : "") . "
            " . $conditions['project_where'] . "
        ";

        $result = Db::query($sql);
        return $result && $result[0]['max_weight'] ? (float)$result[0]['max_weight'] : 0;
    }

    /**
     * 查询平均重量（取每个完整回收链最后一个任务的重量）
     */
    private static function getAvgWeight($params)
    {
//        $sql = "
//            SELECT AVG(t3.weight) as avg_weight
//            FROM sw_task t1
//            INNER JOIN sw_task t3 ON t1.root_task_id = t3.root_task_id
//            WHERE  t1.type = 1 AND t1.is_chain = 1
//            AND t3.type = 3 AND t3.is_chain = 1
//            AND t3.weight > 0
//            AND EXISTS (
//                SELECT 1 FROM sw_task t2
//                WHERE t2.root_task_id = t1.root_task_id
//                AND t2.type = 2 AND t2.is_chain = 1
//            )
//        ";
        $conditions = self::buildWeightConditions($params);

        $sql = "
            SELECT AVG(t3.weight) as avg_weight
            FROM sw_task t1
            INNER JOIN sw_task t3 ON t1.root_task_id = t3.root_task_id
            " . $conditions['project_join'] . "
            WHERE t1.type = 1 AND t1.is_chain = 1
            AND t3.type = 3 AND t3.is_chain = 1
            AND t3.weight > 0
            AND EXISTS (
                SELECT 1 FROM sw_task t2 
                WHERE t2.root_task_id = t1.root_task_id 
                AND t2.type = 2 AND t2.is_chain = 1
                " . (!empty($conditions['sub_query']) ? "AND " . implode(' AND ', $conditions['sub_query']) : "") . "
            )
            " . (!empty($conditions['where']) ? "AND " . implode(' AND ', $conditions['where']) : "") . "
            " . $conditions['project_where'] . "
        ";

        $result = Db::query($sql);
        return $result && $result[0]['avg_weight'] ? (float)$result[0]['avg_weight'] : 0;
    }

    /**
     * 计算最终评分（1-10分）
     * 评分公式：平均 / 最大 * 10
     */
    private static function calculateFinalWeightScore($max, $avg)
    {
        $score = ($avg / $max) * 10;

        // 确保分数在1-10分之间
        return max(1, min(10, (int)round($score)));
    }

}