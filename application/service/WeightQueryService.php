<?php

namespace app\service;

use think\Db;
use think\Log;

/**
 * 重量查询公共服务类
 * 统一处理所有与重量相关的查询，避免重复代码，保证数据一致性
 */
class WeightQueryService
{
    /**
     * 获取累计回收重量（基于task_statistics表）
     * 这是最常用的重量统计，基于完整的回收链
     */
    public static function getTotalRecycledWeight($params)
    {
        try {
            $query = Db::name('task_statistics')
                ->alias('ts')
                ->where('ts.last_task_weight', '>', 0);

            // 应用筛选条件
            self::applyCommonFilters($query, $params);

            return (float)$query->sum('ts.last_task_weight') ?: 0;

        } catch (\Exception $e) {
            Log::error('获取累计回收重量失败: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * 获取上链总重量（基于task表，type=3）
     * 用于项目维度的重量统计
     */
    public static function getTotalChainWeight($params)
    {
        try {
            $query = Db::name('task')
                ->alias('t3')
                ->where('t3.type', 3)
                ->where('t3.is_chain', 1)
                ->where('t3.weight', '>', 0);

            // 应用基础筛选条件
            self::applyTaskFilters($query, $params, 't3');

            return (float)$query->sum('t3.weight') ?: 0;

        } catch (\Exception $e) {
            Log::error('获取上链总重量失败: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * 获取所有项目的总上链重量（用于计算占比）
     * 这是PingR1Service中getTotalChainWeight的优化版本
     */
    public static function getAllProjectsTotalWeight($params)
    {
        try {
            $query = Db::name('task')
                ->alias('t1')
                ->join('sw_task t3', 't1.root_task_id = t3.root_task_id')
                ->where('t1.type', 1)
                ->where('t1.is_chain', 1)
                ->where('t3.type', 3)
                ->where('t3.is_chain', 1)
                ->where('t3.weight', '>', 0)
                ->field('COALESCE(SUM(t3.weight), 0) as total_weight');

            // 应用权限控制
            self::applyPermissionFilter($query, $params, 't1');

            $result = $query->find();
            return (float)($result['total_weight'] ?? 0);

        } catch (\Exception $e) {
            Log::error('获取所有项目总上链重量失败: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * 获取城市维度的上链重量统计
     * 这是ZhuR1Service的核心逻辑提取
     */
    public static function getCityChainWeightStatistics($params)
    {
        try {
            // 1. 子查询：找到每个任务链的最后一个任务
            $subQuery = self::buildLastTaskSubQuery($params);
            $subSql = $subQuery->buildSql();

            // 2. 统计每个城市的总重量
            $cityStats = Db::name('task')
                ->alias('t')
                ->join([$subSql => 'last'], 't.id = last.last_task_id')
                ->field('t.city, SUM(t.weight) as total_weight, COUNT(*) as task_count')
                ->where('t.city', '<>', '')
                ->whereNotNull('t.city')
                ->where('t.is_chain', 1)
                ->group('t.city')
                ->order('total_weight DESC')
                ->limit(5)
                ->select();

            // 3. 计算全局平均重量
            $globalTotalWeight = 0;
            $globalTotalTasks = 0;
            foreach ($cityStats as $stats) {
                $globalTotalWeight += $stats['total_weight'];
                $globalTotalTasks += $stats['task_count'];
            }
            $globalAverageWeight = $globalTotalTasks > 0 ? $globalTotalWeight / $globalTotalTasks : 0;

            // 4. 构建返回数据
            $cities = array_column($cityStats, 'city');
            $totalWeights = array_column($cityStats, 'total_weight');
            // $averageLine = array_fill(0, count($cities), $globalAverageWeight);
            $averageLine = array_map(function($value) {
                return round($value, 2);
            }, array_fill(0, count($cities), $globalAverageWeight));

            return [
                'city' => $cities,
                'total_weight' => $totalWeights,
                'average_line' => $averageLine,
                'global_average' => $globalAverageWeight
            ];

        } catch (\Exception $e) {
            Log::error('获取城市上链重量统计失败: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * 获取时间维度的重量统计趋势
     * 这是ZhuR3Service的核心逻辑提取
     */
    public static function getTimeWeightStatistics($params, $timeFormat = 'Y-m-d')
    {
        try {
            $query = Db::name('task')
                ->alias('t')
                ->field("DATE_FORMAT(FROM_UNIXTIME(t.createtime), '{$timeFormat}') as time_period, COALESCE(SUM(t.weight), 0) as total_weight")
                ->where('t.type', 3)
                ->where('t.is_chain', 1)
                ->where('t.weight', '>', 0)
                ->group('time_period')
                ->order('time_period ASC');

            // 应用基础筛选条件
            self::applyTaskFilters($query, $params, 't');

            $weightStats = $query->select();
            return array_column($weightStats, 'total_weight', 'time_period');

        } catch (\Exception $e) {
            Log::error('获取时间重量统计失败: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * 获取重量统计基准值（最大值、平均值）
     * 用于评分计算
     */
    public static function getWeightBenchmarks($params, $field = 'last_task_weight')
    {
        try {
            $query = Db::name('task_statistics')
                ->where($field, '>', 0);

            // 应用筛选条件
            self::applyCommonFilters($query, $params);

            $result = $query->field([
                "MAX({$field}) as max_weight",
                "AVG({$field}) as avg_weight",
                "SUM({$field}) as total_weight"
            ])->find();

            return [
                'max_weight' => (float)($result['max_weight'] ?? 0),
                'avg_weight' => (float)($result['avg_weight'] ?? 0),
                'total_weight' => (float)($result['total_weight'] ?? 0)
            ];

        } catch (\Exception $e) {
            Log::error('获取重量基准值失败: ' . $e->getMessage());
            return ['max_weight' => 0, 'avg_weight' => 0, 'total_weight' => 0];
        }
    }

    /**
     * 构建最后一个任务的子查询
     */
    private static function buildLastTaskSubQuery($params)
    {
        $query = Db::name('task')
            ->alias('t')
            ->field('t.pid, MAX(t.id) as last_task_id, t.province_code, t.collector_role_id, t.createtime')
            ->where('t.pid', '<>', 0)
            ->group('t.pid');

        // 应用筛选条件
        self::applyTaskFilters($query, $params, 't');

        return $query;
    }

    /**
     * 应用公共筛选条件（适用于task_statistics表）
     */
    private static function applyCommonFilters($query, $params)
    {
        // 省份筛选
        if (isset($params['province_code']) && $params['province_code'] !== '') {
            $query->where('ts.province_code', $params['province_code']);
        }

        // 角色筛选
        if (isset($params['role_id']) && $params['role_id']) {
            $roleId = intval($params['role_id']);
            $query->where("FIND_IN_SET('{$roleId}', ts.collector_role_ids)");
        }

        // 时间范围筛选
        if (!empty($params['start_time']) && !empty($params['end_time'])) {
            $query->whereBetween('ts.first_task_time', [
                intval($params['start_time']),
                intval($params['end_time'])
            ]);
        }

        // 项目分类筛选
        if (isset($params['category_id']) && $params['category_id']) {
            $query->where('ts.category_id', intval($params['category_id']));
        }

        if (isset($params['sub_category_id']) && $params['sub_category_id']) {
            $query->where('ts.sub_category_id', intval($params['sub_category_id']));
        }

        // 权限控制
        self::applyPermissionFilter($query, $params, 'ts');
    }

    /**
     * 应用任务表筛选条件（适用于task表）
     */
    private static function applyTaskFilters($query, $params, $tableAlias = 't')
    {
        // 省份筛选
        if (isset($params['province_code']) && $params['province_code'] !== '') {
            $query->where("{$tableAlias}.province_code", $params['province_code']);
        }

        // 角色筛选
        if (isset($params['role_id']) && $params['role_id']) {
            $query->where("{$tableAlias}.collector_role_id", intval($params['role_id']));
        }

        // 时间范围筛选
        if (!empty($params['start_time']) && !empty($params['end_time'])) {
            $query->whereBetween("{$tableAlias}.createtime", [
                intval($params['start_time']),
                intval($params['end_time'])
            ]);
        }

        // 项目相关筛选
        if (isset($params['category_id']) || isset($params['sub_category_id'])) {
            $query->join('sw_project p', "{$tableAlias}.project_id = p.id");

            if (isset($params['category_id']) && $params['category_id']) {
                $query->where('p.category_id', intval($params['category_id']));
            }

            if (isset($params['sub_category_id']) && $params['sub_category_id']) {
                $query->where('p.sub_category_id', intval($params['sub_category_id']));
            }
        }

        // 权限控制
        self::applyPermissionFilter($query, $params, $tableAlias);
    }

    /**
     * 应用权限筛选
     */
    private static function applyPermissionFilter($query, $params, $tableAlias = 'ts')
    {
        if (!empty($params['admin_id'])) {
            $query->join('admin_project ap', "{$tableAlias}.project_id = ap.project_id and ap.admin_id = " . intval($params['admin_id']));
        }
    }
}