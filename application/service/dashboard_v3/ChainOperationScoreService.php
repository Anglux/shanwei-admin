<?php

namespace app\service\dashboard_v3;

use think\Db;
use think\Log;

/**
 * 回收数据上链次数计算规则：当前筛选条件下平均上链次数（不考虑任何因素，完成一个任务即为一次上链，不是一条完整任务，是每条任务）
 * 回收数据上链采集节点数分数：当前筛选条件下平均上链次数/ 当前筛选条件下同级颗粒度中平均上链次数最多的次数 * 100
 */
class ChainOperationScoreService
{
    /**
     * 获取上链操作分数
     * @param array $params 筛选参数
     * @return array [分数, 平均上链次数, 总上链次数]
     */
    public static function getChainOperationScore($params)
    {
        try {

            // 获取当前筛选条件下的统计数据
            $total = self::getCurrentStats($params);

            if ($total == 0) {
                Log::info('上链次数为0');
                return [0, 0, 0];
            }

            // 获取基准值（同级颗粒度中上链次数最多的值）
            $benchmarkValue = self::getBenchmarkValue($params);

            // 计算分数
            $score = min(100, max(0, round(($total / $benchmarkValue) * 100)));

            return [$score, $total, 0];

        } catch (\Exception $e) {
            Log::error('上链操作分数计算失败');
            return [0, 0, 0];
        }
    }

    /**
     * 获取当前筛选条件下的统计数据
     * @param array $params
     * @return array
     */
    private static function getCurrentStats($params)
    {
        $tableAlias = 'ts';
        $query = Db::name('task_statistics')->alias($tableAlias);

        if (!empty($params['admin_id'])) {
            $query->join('admin_project ap', "{$tableAlias}.project_id = ap.project_id and ap.admin_id = " . intval($params['admin_id']));
        }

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

        // 统计总任务数和总上链任务数
        $result = $query->field([
            'COUNT(*) as total_tasks',
            "SUM({$tableAlias}.chained_task_count) as total_chained_count"
        ])->find();

        // 任务总数
        $total = $result['total_tasks'] ?? 0;
        // 总上链任务数
        $chained = $result['total_chained_count'] ?? 0;

        return $chained;
    }

    /**
     * 获取基准值（同级颗粒度中平均上链次数最多的值）
     * @param array $params
     * @return float
     */
    private static function getBenchmarkValue($params)
    {
        $tableAlias = 'ts';
        $baseQuery = Db::name('task_statistics')->alias($tableAlias)
            ->whereNotNull("{$tableAlias}.province_code")  // 过滤无省份的数据
            ->where("{$tableAlias}.province_code", '<>', '');  // 过滤空字符串

        if (!empty($params['admin_id'])) {
            $baseQuery->join('admin_project ap', "{$tableAlias}.project_id = ap.project_id and ap.admin_id = " . intval($params['admin_id']));
        }

        // 复制相同的筛选条件（不包含省份条件）- 保持原有逻辑
        if (isset($params['role_id']) && $params['role_id']) {
            $roleId = intval($params['role_id']);
            $baseQuery->where("FIND_IN_SET('{$roleId}', {$tableAlias}.collector_role_ids)");
        }

        if (!empty($params['start_time']) && !empty($params['end_time'])) {
            $baseQuery->where("{$tableAlias}.first_task_time", '>=', intval($params['start_time']))
                ->where("{$tableAlias}.first_task_time", '<=', intval($params['end_time']));
        }

        if (isset($params['category_id']) && $params['category_id']) {
            $baseQuery->where("{$tableAlias}.category_id", intval($params['category_id']));
        }

        if (isset($params['sub_category_id']) && $params['sub_category_id']) {
            $baseQuery->where("{$tableAlias}.sub_category_id", intval($params['sub_category_id']));
        }

        // 按省份分组，统计每个省份的上链次数，找出最大值
        $results = $baseQuery->group("{$tableAlias}.province_code")
            ->column("SUM({$tableAlias}.chained_task_count)", 'province_code');

        if (isset($params['province_code']) && $params['province_code'] !== '') {
            // 有省份筛选时：对比基准 = 所有省份数据最高的省份
            $compareBase = max($results);
        } else {
            // 无省份筛选时：对比基准 = 所有省份数据相加 / 省份数量
            $compareBase = array_sum($results) / count($results);
        }

        return (int)$compareBase;
    }


}