<?php

namespace app\service\dashboard_v3;

use think\Db;
use think\Log;

/**
 * 回收链路采集节点数计算规则：当前筛选条件下平均任务链条采集节点数（既配置项目中参与任务的角色数量，注意是角色,不是人数）
 * 回收链路采集节点数分数：当前筛选条件下回收链路采集节点数分数 / 当前筛选条件下同级颗粒度中采集节点数最多的节点数 * 100
 */
class CollectionNodeScoreService
{
    /**
     * 获取采集节点分数
     * @param array $params 筛选参数
     * @return array [分数, 平均节点数]
     */
    public static function getCollectionNodeScore($params)
    {
        try {
            // 获取当前筛选条件下的统计数据
            $total = self::getCurrentStats($params);

            if ($total == 0) {
                Log::info('总任务数（角色）为0');
                return [0, 0];
            }

            // 获取基准值（同级颗粒度中最多的值）
            $benchmarkValue = self::getBenchmarkValue($params);

            // 计算分数
            $score = min(100, max(0, round(($total / $benchmarkValue) * 100)));

            return [$score, $total];
        } catch (\Exception $e) {
            \think\Log::error('采集节点分数计算失败: ' . $e->getMessage());
            return [0, 0];
        }
    }

    /**
     * 获取当前筛选条件下的统计数据
     * @param array $params
     */
    private static function getCurrentStats($params)
    {
        $tableAlias = 'ts';
        $query = Db::name('task_statistics')->alias($tableAlias)
            ->where("{$tableAlias}.province_code", '<>', '');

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

        $totalTaskCount = $query->sum("{$tableAlias}.chain_task_count");

        return $totalTaskCount;
    }

    /**
     * 获取基准值（同级颗粒度中最多的值）
     * @param array $params
     * @return float
     */
    private static function getBenchmarkValue($params)
    {
        $tableAlias = 'ts';
        $query = Db::name('task_statistics')->alias($tableAlias);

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
            ->column("SUM({$tableAlias}.chain_task_count)", 'province_code');

        if (isset($params['province_code']) && $params['province_code'] !== '') {
            // 有省份筛选时：对比基准 = 所有省份数据最高的省份
            $compareBase = max($results);
        } else {
            // 无省份筛选时：对比基准 = 所有省份数据相加 / 省份数量
            $compareBase = array_sum($results) / count($results);
        }

        return $compareBase;
    }
}