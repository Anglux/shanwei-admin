<?php

namespace app\service\dashboard_v3;

use think\Db;

/**
 * 累计回收重量计算规则：当前筛选条件下累计回收重量
 * 累计回收重量分数：当前筛选条件下累计回收重量 /  当前筛选条件下同级颗粒度中累计回收重量最高的数值 * 100
 */
class SimpleWeightScoreService
{
    /**
     * 获取权重分数
     * @param array $params 筛选参数
     * @return array [分数, 权重数据]
     */
    public static function getSimpleWeightScore($params)
    {
        try {
            // 重量
            $total = self::getCurrentStats($params);

            // 基准重量
            $benchmarkValue = self::getBenchmarkValue($params);

            // 得分
            $score = min(100, max(0, round(($total / $benchmarkValue) * 100)));

            return [$score, $total];
        } catch (\Exception $e) {
            print_r($e);die;
            \think\Log::error('权重分数计算失败: ' . $e->getMessage());
            return [0, 0];
        }
    }

    private static function getCurrentStats($params)
    {
        $tableAlias = 'ts';
        $query = Db::name('task_statistics')->alias($tableAlias)
            ->where("{$tableAlias}.last_task_weight", '>', 0);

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

        return (float)$query->sum("{$tableAlias}.last_task_weight") ?: 0;
    }

    private static function getBenchmarkValue($params)
    {
        $tableAlias = 'ts';
        $query = Db::name('task_statistics')->alias($tableAlias)
            ->where("{$tableAlias}.last_task_weight", '>', 0);

        if (!empty($params['admin_id'])) {
            $query->join('admin_project ap', "{$tableAlias}.project_id = ap.project_id and ap.admin_id = " . intval($params['admin_id']));
        }

        // 当前筛选条件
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

        $results = $query->group("{$tableAlias}.province_code")
            ->column('SUM(last_task_weight)', 'province_code');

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