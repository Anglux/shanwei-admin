<?php

namespace app\service;

use think\Db;

/**
 * 各地区的项目上链次数
 * 左三
 *
 * 主要统计维度：
 *
 * 回收链完成率：已完成上链的任务数 / 总任务数
 *
 * 已采集上链数量：状态为2且已上链的任务数量
 *
 * 待采集上链数量：状态为1且未上链的任务数量
 *
 * 完整回收链数量：从源头到回收商整个链条都完成的任务链数量
 *
 * 方法会返回完成率前5的地区数据，包含省份信息、各项统计指标和完成率。您可以根据需要选择使用基础版或详细版的统计方法。
 */
class ZhuL1Service
{


    /**
     * 更高效的SQL版本，使用单个查询（如果数据库支持窗口函数）
     */
    public static function getChainStatisticsOptimized($params)
    {
        try {
            // 使用单个查询获取所有统计数据
            $query = Db::name('task')
                ->alias('t')
                ->field("
                    t.city,
                    COUNT(*) as total_tasks,
                    SUM(CASE WHEN t.status = 2 AND t.is_chain = 1 THEN 1 ELSE 0 END) as completed_tasks,
                    SUM(CASE WHEN t.status = 1 AND t.is_chain = 0 THEN 1 ELSE 0 END) as pending_tasks,
                    ROUND((SUM(CASE WHEN t.status = 2 AND t.is_chain = 1 THEN 1 ELSE 0 END) / COUNT(*)) * 10000) as completion_rate
                ")
                ->where('t.city', '<>', '')
                ->whereNotNull('t.city')
                ->group('t.city')
                ->having('total_tasks > 0');
            // 定义条件映射
            $conditionMap = [
                'category_id' => ['p.category_id', '=', 'int'],
                'sub_category_id' => ['p.sub_category_id', '=', 'int'],
                'province_code' => ['t.province_code', '=', 'string'],
                'role_id' => ['t.collector_role_id', '=', 'int'],
            ];

            // 如果需要关联项目表的条件，先添加JOIN
            if (isset($params['category_id']) || isset($params['sub_category_id'])) {
                $query->join('sw_project p', 't.project_id = p.id');
            }

            // 权限控制：非超管只能查看自己关联的项目
            if (!empty($params['admin_id'])) {
                $query->join('admin_project ap', 't.project_id = ap.project_id and ap.admin_id = ' . intval($params['admin_id']));
            }

            // 添加动态条件
            foreach ($conditionMap as $param => $condition) {
                if (isset($params[$param]) && $params[$param]) {
                    $value = $condition[2] === 'int' ? intval($params[$param]) : $params[$param];
                    $query->where($condition[0], $condition[1], $value);
                }
            }

            // 时间范围条件
            if (!empty($params['start_time']) && !empty($params['end_time'])) {
                $query->whereBetween('t.createtime', [
                    intval($params['start_time']),
                    intval($params['end_time'])
                ]);
            }

            $stats = $query->select();

            // 按完成率排序，取前5名
            usort($stats, function ($a, $b) {
                return $b['completion_rate'] <=> $a['completion_rate'];
            });

            $top5 = array_slice($stats, 0, 5);

            // 构建返回数据
            $city = array_column($top5, 'city');
            $completion_rate = array_column($top5, 'completion_rate');
            $completed_tasks = array_column($top5, 'completed_tasks');
            $pending_tasks = array_column($top5, 'pending_tasks');

            $result = [
                'city' => $city,
                'completion_rate' => $completion_rate,
                'completed_tasks' => $completed_tasks,
                'pending_tasks' => $pending_tasks
            ];

            return $result;

        } catch (\Exception $e) {

            return [];
        }
    }
}