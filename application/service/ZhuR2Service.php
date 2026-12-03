<?php

namespace app\service;

use think\Db;

/**
 * 底部，左一
 */
class ZhuR2Service
{
    /**
     * 获取回收数据上链次数与回收完整率联合统计趋势图数据
     *
     * @param string $timeGranularity 时间颗粒度：day-天, week-周, month-月
     * @param int $projectId 项目ID（可选）
     * @return array
     */
    public static function getRecycleChainStatistics($params)
    {
        $timeGranularity = $params['date_type'] ?? 'day';
        $endTime = !empty($params['end_time']) ? $params['end_time'] : time();
        // 获取时间范围和日期格式
        list($startTime, $endTime, $dateFormat) = self::getTimeParams($timeGranularity, $endTime);

        // 构建基础查询条件
        $baseWhere = [
            'root.createtime' => ['BETWEEN', [$startTime, $endTime]],
        ];

        // 构建额外的where条件
        $additionalWhere = [];

        if (isset($params['province_code']) && $params['province_code']) {
            $additionalWhere['root.province_code'] = $params['province_code'];
        }

        if (isset($params['role_id']) && $params['role_id']) {
            $additionalWhere['root.collector_role_id'] = intval($params['role_id']);
        }

        // 1. 查询上链次数（回收商任务的上链数量）
        $chainQuery = Db::name('task')->alias('root')
            ->field("FROM_UNIXTIME(root.createtime, '{$dateFormat}') as time_period, 
                     COUNT(*) as chain_count")
            ->where($baseWhere)
            ->where($additionalWhere)
            ->where([
                'root.type' => 3,      // 回收商类型
                'root.status' => 2,    // 已采集
                'root.is_chain' => 1   // 已上链
            ]);

        // 如果第一个查询也需要项目相关条件
        if (isset($params['category_id']) || isset($params['sub_category_id'])) {
            $chainQuery->join('sw_project p', 'root.project_id = p.id');

            if (isset($params['category_id']) && $params['category_id']) {
                $chainQuery->where('p.category_id', '=', intval($params['category_id']));
            }

            if (isset($params['sub_category_id']) && $params['sub_category_id']) {
                $chainQuery->where('p.sub_category_id', '=', intval($params['sub_category_id']));
            }
        }

        // 权限控制：非超管只能查看自己关联的项目
        if (!empty($params['admin_id'])) {
            $chainQuery->join('admin_project ap', 'root.project_id = ap.project_id and ap.admin_id = ' . intval($params['admin_id']));
        }

        $chainCounts = $chainQuery->group('time_period')
            ->order('time_period')
            ->select();

        // 2. 查询回收完整率（源头任务是否有对应的回收商完成）
        $completionQuery = Db::name('task')
            ->alias('root')
            ->field("FROM_UNIXTIME(root.createtime, '{$dateFormat}') as time_period,
                     COUNT(DISTINCT root.id) as total_root_tasks,
                     COUNT(DISTINCT CASE WHEN recycle.id IS NOT NULL THEN root.id END) as completed_root_tasks")
            ->join('task recycle', "root.id = recycle.root_task_id AND recycle.type = 3 
            AND recycle.status = 2 AND recycle.is_chain = 1", 'left')
            ->where($baseWhere)
            ->where('root.type', '=', 1);  // 源头任务

        // 添加task表字段条件
        if (!empty($additionalWhere)) {
            $completionQuery->where($additionalWhere);
        }

        // 添加项目相关条件
        if (isset($params['category_id']) || isset($params['sub_category_id'])) {
            $completionQuery->join('sw_project p', 'root.project_id = p.id');

            if (isset($params['category_id']) && $params['category_id']) {
                $completionQuery->where('p.category_id', '=', intval($params['category_id']));
            }

            if (isset($params['sub_category_id']) && $params['sub_category_id']) {
                $completionQuery->where('p.sub_category_id', '=', intval($params['sub_category_id']));
            }
        }

        // 权限控制：非超管只能查看自己关联的项目
        if (!empty($params['admin_id'])) {
            $completionQuery->join('admin_project ap', 'root.project_id = ap.project_id and ap.admin_id = ' . intval($params['admin_id']));
        }
        $completionRates = $completionQuery->group('time_period')
            ->order('time_period')
            ->select();

        // 3. 获取所有时间段
        $allPeriods = self::getAllTimePeriods($startTime, $endTime, $timeGranularity);

        // 4. 构建结果数据
        $result = [
            'time_periods' => array_keys($allPeriods),
            'chain_counts' => [],
            'completion_rates' => []
        ];

        // 填充上链次数数据
        $chainMap = array_column($chainCounts, 'chain_count', 'time_period');
        foreach ($allPeriods as $period => $index) {
            $result['chain_counts'][$index] = isset($chainMap[$period]) ? (int)$chainMap[$period] : 0;
        }

        // 填充完成率数据
        $completionMap = [];
        foreach ($completionRates as $item) {
            if ($item['total_root_tasks'] > 0) {
                $rate = round(($item['completed_root_tasks'] / $item['total_root_tasks']) * 100, 2);
                $completionMap[$item['time_period']] = $rate;
            }
        }

        foreach ($allPeriods as $period => $index) {
            $result['completion_rates'][$index] = isset($completionMap[$period]) ? $completionMap[$period] : 0;
        }

        return $result;
    }

    /**
     * 获取时间参数
     */
    private static function getTimeParams($granularity, $endTime)
    {

        switch ($granularity) {
            case 'year':
                $startTime = strtotime('-6 years', $endTime);
                $dateFormat = '%Y'; // 年份
                break;
            case 'week':
                $startTime = strtotime('-6 weeks', $endTime);
                $dateFormat = '%Y-%u'; // 年份和周数
                break;
            case 'month':
                $startTime = strtotime('-6 months', $endTime);
                $dateFormat = '%Y-%m'; // 年份和月份
                break;
            case 'day':
            default:
                $startTime = strtotime('-6 days', $endTime);
                $dateFormat = '%Y-%m-%d'; // 年月日
                break;
        }

        return [$startTime, $endTime, $dateFormat];
    }

    /**
     * 获取所有时间段（使用SQL生成，避免循环）
     */
    private static function getAllTimePeriods($startTime, $endTime, $granularity)
    {
        $periods = [];
        $current = $startTime;
        $index = 0;

        while ($current <= $endTime) {
            switch ($granularity) {
                case 'week':
                    $period = date('Y-W', $current);
                    $current = strtotime('+1 week', $current);
                    break;
                case 'month':
                    $period = date('Y-m', $current);
                    $current = strtotime('+1 month', $current);
                    break;
                case 'day':
                default:
                    $period = date('Y-m-d', $current);
                    $current = strtotime('+1 day', $current);
                    break;
            }
            $periods[$period] = $index++;
        }

        return $periods;
    }
}