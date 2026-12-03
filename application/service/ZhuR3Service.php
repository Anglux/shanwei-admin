<?php

namespace app\service;

use think\Db;

/**
 * 底部，右一
 */
class ZhuR3Service
{
    /**
     * 获取上链总重量统计趋势图数据
     *
     * @param string $timeGranularity 时间颗粒度：day-天, week-周, month-月
     * @param int $projectId 项目ID（可选）
     * @return array
     */
    public static function getChainWeightStatistics($params)
    {
        $timeGranularity = $params['date_type'] ?? 'day';
        $endTime = !empty($params['end_time']) ? $params['end_time'] : time();
        // 获取时间范围和日期格式
        list($startTime, $endTime, $dateFormat) = self::getTimeParams($timeGranularity, $endTime);

        // 定义条件映射
        $taskConditions = [
            'province_code' => ['t.province_code', '=', 'string'], // province_code是字符串
            'role_id' => ['t.collector_role_id', '=', 'int'],
        ];

        $projectConditions = [
            'category_id' => ['p.category_id', '=', 'int'],
            'sub_category_id' => ['p.sub_category_id', '=', 'int'],
        ];

        // 查询上链重量统计数据
        $query = Db::name('task')
            ->alias('t')
            ->field("FROM_UNIXTIME(t.createtime, '{$dateFormat}') as time_period, 
                 COALESCE(SUM(t.weight), 0) as total_weight")
            ->where([
                't.createtime' => ['BETWEEN', [$startTime, $endTime]],
                't.is_chain' => 1,   // 已上链的任务
                't.type' => 3        // 回收商任务（最后一个任务）
            ]);

        // 添加task表条件
        foreach ($taskConditions as $param => $condition) {
            if (isset($params[$param]) && $params[$param] !== '') {
                $value = $condition[2] === 'int' ? intval($params[$param]) : $params[$param];
                $query->where($condition[0], $condition[1], $value);
            }
        }

        // 添加项目表条件
        if (isset($params['category_id']) || isset($params['sub_category_id'])) {
            $query->join('sw_project p', 't.project_id = p.id');

            foreach ($projectConditions as $param => $condition) {
                if (isset($params[$param]) && $params[$param] !== '') {
                    $value = $condition[2] === 'int' ? intval($params[$param]) : $params[$param];
                    $query->where($condition[0], $condition[1], $value);
                }
            }
        }

        // 权限控制：非超管只能查看自己关联的项目
        if (!empty($params['admin_id'])) {
            $query->join('admin_project ap', 't.project_id = ap.project_id and ap.admin_id = ' . intval($params['admin_id']));
        }

        $weightStats = $query->group('time_period')
            ->order('time_period')
            ->select();

        // 获取所有时间段
        $allPeriods = self::getAllTimePeriods($startTime, $endTime, $timeGranularity);

        // 构建结果数据
        $result = [
            'time_periods' => array_keys($allPeriods),
            'chain_weights' => []
        ];

        // 构建重量映射表
        $weightMap = array_column($weightStats, 'total_weight', 'time_period');

        // 填充重量数据
        foreach ($allPeriods as $period => $index) {
            $result['chain_weights'][$index] = isset($weightMap[$period]) ? (float)$weightMap[$period] : 0;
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
     * 获取所有时间段
     */
    private static function getAllTimePeriods($startTime, $endTime, $granularity)
    {
        $periods = [];
        $current = $startTime;
        $index = 0;

        while ($current <= $endTime) {
            switch ($granularity) {
                case 'year':
                    $period = date('Y', $current);
                    $current = strtotime('+1 year', $current);
                    break;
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