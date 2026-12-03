<?php

namespace app\service\dashboard_v3;

use think\Db;

/**
 * 完整回收链上链所需时间计算规则：当前筛选条件下平均完整回收链上链做需时间
 * 完整回收链上链所需时间分数：当前筛选条件下同级颗粒度中完整回收链上链平均所需时间的最短时间 / 当前筛选条件下完整回收链上链平均所需时间 * 100
 */
class ChainCompletionTimeScoreService
{
    /**
     * 获取链完成时间分数
     * @param array $params 筛选参数
     * @return array [分数, 时间数据]
     */
    public static function getChainCompletionTimeScore($params)
    {
        try {
            // 天数
            $total = self::getCurrentStats($params);

            // 基准天数
            $benchmarkValue = self::getBenchmarkValue($params);

            // 计算分数
            $score = min(100, max(0, round(($total / $benchmarkValue) * 100)));

            return [$score, $total];
        } catch (\Exception $e) {
            \think\Log::error('链完成时间分数计算失败: ' . $e->getMessage());
            return [0, 0];
        }
    }

    private static function getCurrentStats($params)
    {
        $tableAlias = 'ts';
        $query = Db::name('task_statistics')->alias($tableAlias)
            ->where("{$tableAlias}.is_chain_complete", 1)
            ->where("{$tableAlias}.last_chain_time", '>', 0)
            ->where("{$tableAlias}.first_task_time", '>', 0)
            ->where("{$tableAlias}.last_chain_time", '>', "{$tableAlias}.first_task_time");

        if (!empty($params['admin_id'])) {
            $query->join('admin_project ap', "{$tableAlias}.project_id = ap.project_id and ap.admin_id = " . intval($params['admin_id']));
        }

        // 当前筛选条件
        if (isset($params['province_code']) && $params['province_code'] !== '') {
            $query->where("{$tableAlias}.province_code", $params['province_code']);
        }

        if (isset($params['role_id']) && $params['role_id']) {
            $roleId = intval($params['role_id']);
            $query->where("FIND_IN_SET('{$roleId}', {$tableAlias}.collector_role_ids)");
        }

        if (!empty($params['start_time']) && !empty($params['end_time'])) {
            $query->where("{$tableAlias}.first_task_time", '>=', intval($params['start_time']))
                ->where("{$tableAlias}.first_task_time", '<=', intval($params['end_time']));
        }

        if (isset($params['category_id']) && $params['category_id']) {
            $query->where("{$tableAlias}.category_id", intval($params['category_id']));
        }

        if (isset($params['sub_category_id']) && $params['sub_category_id']) {
            $query->where("{$tableAlias}.sub_category_id", intval($params['sub_category_id']));
        }

        // 计算当前筛选条件下的平均完成时间
        $result = $query->field([
            'COUNT(*) as total_chains',
            "AVG({$tableAlias}.last_chain_time - {$tableAlias}.first_task_time) as avg_seconds"
        ])->find();

        $totalChains = (int)($result['total_chains'] ?? 0);
        $avgSeconds = (float)($result['avg_seconds'] ?? 0);

        if ($totalChains === 0) {
            return 0;
        }

        // 转换为天数（展示数值）
        $currentAvgDays = self::secondsToDays($avgSeconds);

        return $currentAvgDays;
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

    private static function getBenchmarkValue($params)
    {
        $tableAlias = 'ts';
        $query = Db::name('task_statistics')->alias($tableAlias)
            ->where("{$tableAlias}.is_chain_complete", 1)
            ->where("{$tableAlias}.last_chain_time", '>', 0)
            ->where("{$tableAlias}.first_task_time", '>', 0)
            ->where("{$tableAlias}.last_chain_time", '>', "{$tableAlias}.first_task_time");

        if (!empty($params['admin_id'])) {
            $query->join('admin_project ap', "{$tableAlias}.project_id = ap.project_id and ap.admin_id = " . intval($params['admin_id']));
        }

        if (isset($params['role_id']) && $params['role_id']) {
            $roleId = intval($params['role_id']);
            $query->where("FIND_IN_SET('{$roleId}', {$tableAlias}.collector_role_ids)");
        }

        if (!empty($params['start_time']) && !empty($params['end_time'])) {
            $query->where("{$tableAlias}.first_task_time", '>=', intval($params['start_time']))
                ->where("{$tableAlias}.first_task_time", '<=', intval($params['end_time']));
        }

        if (isset($params['category_id']) && $params['category_id']) {
            $query->where("{$tableAlias}.category_id", intval($params['category_id']));
        }

        if (isset($params['sub_category_id']) && $params['sub_category_id']) {
            $query->where("{$tableAlias}.sub_category_id", intval($params['sub_category_id']));
        }

        // 计算当前筛选条件下的平均完成时间
        $results = $query->group("{$tableAlias}.province_code")
            ->column("AVG({$tableAlias}.last_chain_time - {$tableAlias}.first_task_time)", 'province_code');

        if (isset($params['province_code']) && $params['province_code'] !== '') {
            // 有省份筛选时：对比基准 = 所有省份数据最高的省份
            $compareBase = max($results);
        } else {
            // 无省份筛选时：对比基准 = 所有省份数据相加 / 省份数量
            $compareBase = array_sum($results) / count($results);
        }

        return self::secondsToDays($compareBase);
    }
}