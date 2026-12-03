<?php

namespace app\service\dashboard_v3;

use think\Db;
use app\service\WeightQueryService;

class Top1V3Service
{
    /**
     * 获取总基准值（无筛选条件）
     */
    private static function getTotalBenchmark($field, $function = 'MAX', $extraConditions = [])
    {
        try {
            $query = Db::name('task_statistics');

            // 添加额外条件
            if (!empty($extraConditions)) {
                foreach ($extraConditions as $condition) {
                    if (is_array($condition) && count($condition) === 3) {
                        $query->where($condition[0], $condition[1], $condition[2]);
                    } else {
                        $query->where($condition);
                    }
                }
            }

            $result = $query->field("{$function}({$field}) as benchmark")->find();
            return $result['benchmark'] ?? 0;
        } catch (\Exception $e) {
            \think\Log::error("获取总基准值失败: " . $e->getMessage());
            return 0;
        }
    }

    public static function getCompletionScore($params)
    {
        try {
            // 构建查询条件 - 当前筛选条件
            $query = Db::name('task_statistics');

            if (isset($params['province_code']) && $params['province_code'] !== '') {
                $query->where('province_code', $params['province_code']);
            }

            if (isset($params['role_id']) && $params['role_id']) {
                $roleId = intval($params['role_id']);
                $query->where("FIND_IN_SET('{$roleId}', collector_role_ids)");
            }

            if (!empty($params['start_time']) && !empty($params['end_time'])) {
                $query->where('first_task_time', '>=', intval($params['start_time']))
                    ->where('first_task_time', '<=', intval($params['end_time']));
            }

            if (isset($params['category_id']) && $params['category_id']) {
                $query->where('category_id', intval($params['category_id']));
            }

            if (isset($params['sub_category_id']) && $params['sub_category_id']) {
                $query->where('sub_category_id', intval($params['sub_category_id']));
            }

            // 统计当前筛选条件下的任务链数和完成数
            $result = $query->field([
                'COUNT(*) as total_chains',
                'SUM(is_chain_complete) as completed_chains'
            ])->find();

            $currentCompletedChains = (int)($result['completed_chains'] ?? 0);
            $currentTotalChains = (int)($result['total_chains'] ?? 0);

            // 计算当前完成率
            $currentCompletionRate = $currentTotalChains > 0 ?
                ($currentCompletedChains / $currentTotalChains) * 100 : 0;

            if ($currentCompletedChains === 0 || $currentTotalChains === 0) {
                return [0, round($currentCompletionRate, 0)];
            }

            // 获取所有省份的平均值
            $provinceAverages = self::getProvinceAverages($params);

            if (empty($provinceAverages)) {
                return [0, round($currentCompletionRate, 0)];
            }

            // 确定基准值
            if (isset($params['province_code']) && $params['province_code'] !== '') {
                // 有省份筛选：取所有省份平均值中的最大值
                $benchmarkValue = max($provinceAverages);
            } else {
                // 无省份筛选：取所有省份平均值的平均值
                $benchmarkValue = array_sum($provinceAverages) / count($provinceAverages);
            }

            if ($benchmarkValue === 0) {
                return [0, round($currentCompletionRate, 0)];
            }

            // 计算分数：当前完成数 / 基准值 × 100
            $score = min(100, max(0, ($currentCompletedChains / $benchmarkValue) * 100));

            return [round($score, 0), round($currentCompletionRate, 0)];

        } catch (\Exception $e) {
            \think\Log::error('计算回收完整率失败: ' . $e->getMessage());
            return [0, 0];
        }
    }

    /**
     * 获取各省份的平均值（每个省份的总链数）
     */
    private static function getProvinceAverages($params)
    {
        try {
            // 基础查询构建器（不包含省份条件）
            $baseQuery = Db::name('task_statistics');

            // 复制相同的筛选条件（不包含省份条件）
            if (isset($params['role_id']) && $params['role_id']) {
                $roleId = intval($params['role_id']);
                $baseQuery->where("FIND_IN_SET('{$roleId}', collector_role_ids)");
            }

            if (!empty($params['start_time']) && !empty($params['end_time'])) {
                $baseQuery->where('first_task_time', '>=', intval($params['start_time']))
                    ->where('first_task_time', '<=', intval($params['end_time']));
            }

            if (isset($params['category_id']) && $params['category_id']) {
                $baseQuery->where('category_id', intval($params['category_id']));
            }

            if (isset($params['sub_category_id']) && $params['sub_category_id']) {
                $baseQuery->where('sub_category_id', intval($params['sub_category_id']));
            }

            // 按省份分组统计每个省份的总链数（这就是每个省份的平均值）
            $provinceResults = $baseQuery->field([
                'province_code',
                'COUNT(*) as province_total_chains'
            ])->group('province_code')->select();

            $provinceAverages = [];
            foreach ($provinceResults as $result) {
                $provinceCode = $result['province_code'];
                $totalChains = (int)($result['province_total_chains'] ?? 0);
                $provinceAverages[$provinceCode] = $totalChains;
            }

            return $provinceAverages;

        } catch (\Exception $e) {
            \think\Log::error('获取省份平均值失败: ' . $e->getMessage());
            return [];
        }
    }

    public static function getChainOperationScore($params)
    {
        try {
            $query = Db::name('task_statistics');

            // 当前筛选条件
            if (isset($params['province_code']) && $params['province_code'] !== '') {
                $query->where('province_code', $params['province_code']);
            }

            if (isset($params['role_id']) && $params['role_id']) {
                $roleId = intval($params['role_id']);
                $query->where("FIND_IN_SET('{$roleId}', collector_role_ids)");
            }

            if (!empty($params['start_time']) && !empty($params['end_time'])) {
                $query->where('first_task_time', '>=', intval($params['start_time']))
                    ->where('first_task_time', '<=', intval($params['end_time']));
            }

            if (isset($params['category_id']) && $params['category_id']) {
                $query->where('category_id', intval($params['category_id']));
            }

            if (isset($params['sub_category_id']) && $params['sub_category_id']) {
                $query->where('sub_category_id', intval($params['sub_category_id']));
            }

            // 统计当前筛选条件下的平均上链次数
            $result = $query->field([
                'SUM(chain_task_count) as total_tasks',
                'SUM(chained_task_count) as chained_tasks',
                'AVG(chained_task_count) as avg_chained_tasks'
            ])->find();

            $totalTasks = (int)($result['total_tasks'] ?? 0);
            // $chainedTasks是当前筛选条件下平均上链次数
            $chainedTasks = (int)($result['chained_tasks'] ?? 0);
            $currentAvgChainedTasks = (float)($result['avg_chained_tasks'] ?? 0);

            if ($totalTasks === 0) {
                return [0, 0, 0]; // [百分比, 平均上链次数, 总上链次数]
            }

            // 获取总基准值（无筛选条件的最大平均上链次数）
            $totalMaxAvgChainedTasks = self::getTotalBenchmark('chained_task_count', 'AVG');

            // 计算分数：当前平均上链次数 / 总最大平均上链次数 * 100
            $score = $totalMaxAvgChainedTasks > 0 ? ($currentAvgChainedTasks / $totalMaxAvgChainedTasks) * 100 : 0;

            return [round($score, 0), round($currentAvgChainedTasks, 2), $chainedTasks];

        } catch (\Exception $e) {
            \think\Log::error('计算上链次数百分比失败: ' . $e->getMessage());
            return [0, 0, 0];
        }
    }

    public static function getCollectionNodeScore($params)
    {
        try {
            $query = Db::name('task_statistics');

            // 当前筛选条件
            if (isset($params['province_code']) && $params['province_code'] !== '') {
                $query->where('province_code', $params['province_code']);
            }

            if (isset($params['role_id']) && $params['role_id']) {
                $roleId = intval($params['role_id']);
                $query->where("FIND_IN_SET('{$roleId}', collector_role_ids)");
            }

            if (!empty($params['start_time']) && !empty($params['end_time'])) {
                $query->where('first_task_time', '>=', intval($params['start_time']))
                    ->where('first_task_time', '<=', intval($params['end_time']));
            }

            if (isset($params['category_id']) && $params['category_id']) {
                $query->where('category_id', intval($params['category_id']));
            }

            if (isset($params['sub_category_id']) && $params['sub_category_id']) {
                $query->where('sub_category_id', intval($params['sub_category_id']));
            }

            // 统计当前筛选条件下的平均采集节点数
            $result = $query->field([
                'AVG(chain_task_count) as avg_collection_nodes'
            ])->find();

            $currentAvgNodes = (float)($result['avg_collection_nodes'] ?? 0);

            if ($currentAvgNodes === 0) {
                return [0, 0]; // [百分比, 平均节点数]
            }

            // 获取总基准值（无筛选条件的最大平均采集节点数）
            $totalMaxAvgNodes = self::getTotalBenchmark('chain_task_count', 'AVG');

            // 计算分数：当前平均节点数 / 总最大平均节点数 * 100
            $score = $totalMaxAvgNodes > 0 ? ($currentAvgNodes / $totalMaxAvgNodes) * 100 : 0;

            return [round($score, 0), round($currentAvgNodes, 2)];

        } catch (\Exception $e) {
            \think\Log::error('计算采集节点完成率失败: ' . $e->getMessage());
            return [0, 0];
        }
    }

    public static function getChainCompletionTimeScore($params)
    {
        try {
            $query = Db::name('task_statistics')
                ->where('is_chain_complete', 1)
                ->where('last_chain_time', '>', 0)
                ->where('first_task_time', '>', 0)
                ->where('last_chain_time', '>', 'first_task_time');

            // 当前筛选条件
            if (isset($params['province_code']) && $params['province_code'] !== '') {
                $query->where('province_code', $params['province_code']);
            }

            if (isset($params['role_id']) && $params['role_id']) {
                $roleId = intval($params['role_id']);
                $query->where("FIND_IN_SET('{$roleId}', collector_role_ids)");
            }

            if (!empty($params['start_time']) && !empty($params['end_time'])) {
                $query->where('first_task_time', '>=', intval($params['start_time']))
                    ->where('first_task_time', '<=', intval($params['end_time']));
            }

            if (isset($params['category_id']) && $params['category_id']) {
                $query->where('category_id', intval($params['category_id']));
            }

            if (isset($params['sub_category_id']) && $params['sub_category_id']) {
                $query->where('sub_category_id', intval($params['sub_category_id']));
            }

            // 计算当前筛选条件下的平均完成时间
            $result = $query->field([
                'COUNT(*) as total_chains',
                'AVG(last_chain_time - first_task_time) as avg_seconds'
            ])->find();

            $totalChains = (int)($result['total_chains'] ?? 0);
            $avgSeconds = (float)($result['avg_seconds'] ?? 0);

            if ($totalChains === 0) {
                return [0, 0];
            }

            // 转换为天数（展示数值）
            $currentAvgDays = self::secondsToDays($avgSeconds);

            // 获取总基准值（无筛选条件的最短平均完成时间）
            $totalMinAvgDays = self::getTotalMinCompletionTime();

            // 计算分数：总最短时间 / 当前平均时间 * 100
            $score = $currentAvgDays > 0 ? ($totalMinAvgDays / $currentAvgDays) * 100 : 0;

            // 返回百分比和平均完成时间
            return [round(min($score, 100), 0), round($currentAvgDays, 0)];

        } catch (\Exception $e) {
            \think\Log::error('统计上链时间失败: ' . $e->getMessage());
            return [0, 0];
        }
    }

    /**
     * 获取总基准的最短平均完成时间（无筛选条件）
     */
    private static function getTotalMinCompletionTime()
    {
        try {
            $result = Db::name('task_statistics')
                ->where('is_chain_complete', 1)
                ->where('last_chain_time', '>', 0)
                ->where('first_task_time', '>', 0)
                ->where('last_chain_time', '>', 'first_task_time')
                ->field([
                    'AVG(last_chain_time - first_task_time) as avg_seconds'
                ])->find();

            $avgSeconds = (float)($result['avg_seconds'] ?? 0);
            return self::secondsToDays($avgSeconds);
        } catch (\Exception $e) {
            \think\Log::error('获取总最短完成时间失败: ' . $e->getMessage());
            return 0;
        }
    }

    public static function getSimpleWeightScore($params)
    {
        try {
            // 使用公共重量查询服务获取累计回收重量
            $currentTotalWeight = WeightQueryService::getTotalRecycledWeight($params);

            if ($currentTotalWeight === 0) {
                return [0, 0];
            }

            // 获取总基准值（无筛选条件的最大累计回收重量）
            $totalMaxWeight = self::getTotalBenchmark('last_task_weight', 'SUM', [
                ['is_chain_complete', '=', 1],
                ['last_task_weight', '>', 0]
            ]);

            // 计算分数：当前累计重量 / 总最大累计重量 * 100
            $score = $totalMaxWeight > 0 ? ($currentTotalWeight / $totalMaxWeight) * 100 : 0;

            // 返回百分比和累计重量
            return [round(min($score, 100), 0), round($currentTotalWeight, 0)];

        } catch (\Exception $e) {
            \think\Log::error('统计回收重量失败: ' . $e->getMessage());
            return [0, 0];
        }
    }

    /**
     * 将秒数转换为天数（24小时=1天，超过24小时进1天）
     */
    private static function secondsToDays($seconds)
    {
        if ($seconds <= 0) {
            return 0;
        }
        $hours = $seconds / 3600;
        $days = ceil($hours / 24); // 使用ceil向上取整，25小时=2天
        return $days;
    }
}