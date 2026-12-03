<?php

namespace app\service\dashboard_v2;

use think\Db;

class Top1V2Service
{
    public static function getCompletionScore($params)
    {
        try {
            // 构建查询条件
            $query = Db::name('task_statistics');

            // 省份条件
            if (isset($params['province_code']) && $params['province_code'] !== '') {
                $query->where('province_code', $params['province_code']);
            }

            // 角色条件 - 注意：这里需要处理角色ID在 collector_role_ids 中的匹配
            if (isset($params['role_id']) && $params['role_id']) {
                $roleId = intval($params['role_id']);
                $query->where("FIND_IN_SET('{$roleId}', collector_role_ids)");
            }

            // 时间范围条件
            if (!empty($params['start_time']) && !empty($params['end_time'])) {
                $query->where('first_task_time', '>=', intval($params['start_time']))
                    ->where('first_task_time', '<=', intval($params['end_time']));
            }

            // 项目分类条件
            if (isset($params['category_id']) && $params['category_id']) {
                $query->where('category_id', intval($params['category_id']));
            }

            // 项目子分类条件
            if (isset($params['sub_category_id']) && $params['sub_category_id']) {
                $query->where('sub_category_id', intval($params['sub_category_id']));
            }

            // 统计总任务链数和已完成的任务链数
            $result = $query->field([
                'COUNT(*) as total_chains',
                'SUM(is_chain_complete) as completed_chains'
            ])
                ->find();

            $totalChains = (int)($result['total_chains'] ?? 0);
            $completedChains = (int)($result['completed_chains'] ?? 0);

            // 如果没有任务链，返回0
            if ($totalChains === 0) {
                return 0;
            }

            // 计算完成率百分比 (0-100)
            $completionRate = ($completedChains / $totalChains) * 100;

            return round($completionRate, 0); // 没有小数

        } catch (\Exception $e) {
            // 记录错误日志
            \think\Log::error('计算回收完整率失败: ' . $e->getMessage());
            return 0;
        }
    }

    public static function getChainOperationScore($params)
    {
        try {
            // 构建查询条件
            $query = Db::name('task_statistics');

            // 省份条件
            if (isset($params['province_code']) && $params['province_code'] !== '') {
                $query->where('province_code', $params['province_code']);
            }

            // 角色条件
            if (isset($params['role_id']) && $params['role_id']) {
                $roleId = intval($params['role_id']);
                $query->where("FIND_IN_SET('{$roleId}', collector_role_ids)");
            }

            // 时间范围条件
            if (!empty($params['start_time']) && !empty($params['end_time'])) {
                $query->where('first_task_time', '>=', intval($params['start_time']))
                    ->where('first_task_time', '<=', intval($params['end_time']));
            }

            // 项目分类条件
            if (isset($params['category_id']) && $params['category_id']) {
                $query->where('category_id', intval($params['category_id']));
            }

            // 项目子分类条件
            if (isset($params['sub_category_id']) && $params['sub_category_id']) {
                $query->where('sub_category_id', intval($params['sub_category_id']));
            }

            // 统计总上链任务数和总任务数
            $result = $query->field([
                'SUM(chain_task_count) as total_tasks',
                'SUM(chained_task_count) as chained_tasks'
            ])
                ->find();

            $totalTasks = (int)($result['total_tasks'] ?? 0);
            $chainedTasks = (int)($result['chained_tasks'] ?? 0);

            // 如果没有任务，返回0
            if ($totalTasks === 0) {
                return 0;
            }

            // 计算上链操作占比百分比 (0-100)
            $chainOperationRate = ($chainedTasks / $totalTasks) * 100;

            $chainCount = round($chainOperationRate, 0); // 没有小数
            return [$chainCount, $chainedTasks];

        } catch (\Exception $e) {
            \think\Log::error('计算上链次数百分比失败: ' . $e->getMessage());
            return [0, 0];
        }
    }

    public static function getCollectionNodeScore($params)
    {
        try {
            $query = Db::name('task_statistics');

            // 添加过滤条件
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

            // 统计总采集节点数和已完成上链的采集节点数
            $result = $query->field([
                'SUM(chain_task_count) as total_collection_nodes',
                'SUM(CASE WHEN is_chain_complete = 1 THEN chain_task_count ELSE 0 END) as completed_collection_nodes'
            ])
                ->find();

            $totalNodes = (int)($result['total_collection_nodes'] ?? 0);
            $completedNodes = (int)($result['completed_collection_nodes'] ?? 0);

            // 如果没有采集节点，返回0
            if ($totalNodes === 0) {
                return 0;
            }

            // 计算完成率百分比
            $completionRate = ($completedNodes / $totalNodes) * 100;

            $chainNodeCount = round($completionRate, 0);

            return [$chainNodeCount, $completedNodes];

        } catch (\Exception $e) {
            \think\Log::error('计算采集节点完成率失败: ' . $e->getMessage());
            return [0, 0];
        }
    }

    public static function getChainCompletionTimeScore($params)
    {
        try {
            $query = Db::name('task_statistics')
                ->where('is_chain_complete', 1) // 只统计完整上链的任务链
                ->where('last_chain_time', '>', 0) // 确保有上链时间
                ->where('first_task_time', '>', 0) // 确保有开始时间
                ->where('last_chain_time', '>', 'first_task_time'); // 确保时间逻辑正确

            // 添加过滤条件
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

            // 使用SQL聚合函数一次性计算所有统计
            $result = $query->field([
                'COUNT(*) as total_chains',
                'MIN(last_chain_time - first_task_time) as min_seconds',
                'AVG(last_chain_time - first_task_time) as avg_seconds',
                'MAX(last_chain_time - first_task_time) as max_seconds'
            ])
                ->find();

            $totalChains = (int)($result['total_chains'] ?? 0);

            if ($totalChains === 0) {
                return [
                    'min_days' => 0,
                    'avg_days' => 0,
                    'completion_rate' => 0,
//                    'total_chains' => 0
                ];
            }

            $minSeconds = (int)($result['min_seconds'] ?? 0);
            $avgSeconds = (float)($result['avg_seconds'] ?? 0);

            // 转换为天数（24小时=1天，超过24小时进1天）
            $minDays = self::secondsToDays($minSeconds);
            $avgDays = self::secondsToDays($avgSeconds);

            // 计算完成率百分比（基于目标时间，比如目标是在1天内完成）
            $completionRate = self::calculateCompletionRate($avgDays, $minDays);

            return [
                'min_days' => $minDays,
                'avg_days' => round($avgDays, 2),
                'completion_rate' => round($completionRate, 0),
//                'total_chains' => $totalChains,
//                'min_hours' => round($minSeconds / 3600, 2),
//                'avg_hours' => round($avgSeconds / 3600, 2)
            ];

        } catch (\Exception $e) {
            \think\Log::error('统计上链时间失败: ' . $e->getMessage());
            return [
                'min_days' => 0,
                'avg_days' => 0,
                'completion_rate' => 0,
                'total_chains' => 0
            ];
        }
    }

    /**
     * 将秒数转换为天数（24小时=1天，超过24小时进1天）
     */
    private static function secondsToDays($seconds)
    {
        $hours = $seconds / 3600;
        $days = ceil($hours / 24); // 使用ceil向上取整，25小时=2天
        return $days;
    }

    /**
     * 计算完成率百分比
     */
    private static function calculateCompletionRate($actualDays, $targetDays)
    {
        if ($actualDays <= 0) {
            return 100;
        }

        if ($actualDays <= $targetDays) {
            // 如果实际时间小于等于目标时间，完成率100%
            return 100;
        } else {
            // 如果超过目标时间，按比例计算完成率
            $completionRate = ($targetDays / $actualDays) * 100;
            return min($completionRate, 100); // 最高100%
        }
    }

    public static function getSimpleWeightScore($params)
    {
        try {
            $query = Db::name('task_statistics')
                ->where('is_chain_complete', 1) // 只统计完整上链的任务链
                ->where('last_task_weight', '>', 0); // 确保有重量数据

            // 添加过滤条件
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

            // 使用SQL聚合函数一次性计算所有统计
            $result = $query->field([
                'COUNT(*) as total_chains',
                'MAX(last_task_weight) as max_weight',
                'AVG(last_task_weight) as avg_weight',
                'SUM(last_task_weight) as total_weight'
            ])
                ->find();

            $totalChains = (int)($result['total_chains'] ?? 0);

            if ($totalChains === 0) {
                return [
                    'max_weight' => 0,
                    'completion_rate' => 0,
//                    'avg_weight' => 0,
//                    'total_weight' => 0,
//                    'total_chains' => 0
                ];
            }

            $maxWeight = (float)($result['max_weight'] ?? 0);
            $avgWeight = (float)($result['avg_weight'] ?? 0);
            $totalWeight = (float)($result['total_weight'] ?? 0);

            // 计算完成率百分比（基于最大重量和平均重量的比较）
            $completionRate = self::calculateWeightCompletionRate($avgWeight, $maxWeight);

            return [
                'max_weight' => round($maxWeight, 0),
                'completion_rate' => round($completionRate, 0),
//                'avg_weight' => round($avgWeight, 0),
//                'total_weight' => round($totalWeight, 0),
//                'total_chains' => $totalChains
            ];

        } catch (\Exception $e) {
            \think\Log::error('统计回收重量失败: ' . $e->getMessage());
            return [
                'max_weight' => 0,
                'completion_rate' => 0,
//                'avg_weight' => 0,
//                'total_weight' => 0,
//                'total_chains' => 0
            ];
        }
    }

    /**
     * 计算重量完成率百分比
     * 基于平均重量与最大重量的比较
     */
    private static function calculateWeightCompletionRate($avgWeight, $maxWeight)
    {
        if ($maxWeight <= 0) {
            return 0;
        }

        // 平均重量占最大重量的百分比
        $completionRate = ($avgWeight / $maxWeight) * 100;

        return min($completionRate, 100); // 最高100%
    }

}