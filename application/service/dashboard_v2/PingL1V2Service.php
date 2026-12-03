<?php

namespace app\service\dashboard_v2;

use think\Db;
use tool\StringArrayHelper;

class PingL1V2Service
{
    public static function getData($params)
    {
        $query = Db::name('task_statistics')
            ->alias('ts')
            ->join('sw_project p', 'ts.project_id = p.id')
            ->field('ts.project_id, p.name AS project_name, COUNT(ts.root_task_id) AS full_chain_count')
            ->group('ts.project_id')
            ->order('full_chain_count DESC');

        // 权限控制：非超管只能查看自己关联的项目
        if (!empty($params['admin_id'])) {
            $query->join('admin_project ap', 'p.id = ap.project_id and ap.admin_id = ' . intval($params['admin_id']));
        }

        // 支持按角色ID筛选（使用FIND_IN_SET）
        if (!empty($params['role_id'])) {
            $query->where("FIND_IN_SET('{$params['role_id']}', ts.collector_role_ids)");
        }

        // 其他条件
        $conditions = [
            'category_id' => ['p.category_id', '='],
            'sub_category_id' => ['p.sub_category_id', '='],
            'province_code' => ['ts.province_code', '='],
        ];

        foreach ($conditions as $param => $fieldInfo) {
            if (isset($params[$param]) && $params[$param]) {
                $query->where($fieldInfo[0], $fieldInfo[1], $params[$param]);
            }
        }

        // 时间范围条件
        if (!empty($params['start_time']) && !empty($params['end_time'])) {
            $query->where('ts.first_task_time', '>=', intval($params['start_time']))
                ->where('ts.first_task_time', '<=', intval($params['end_time']));
        }

        $countQuery = clone $query;
        $list = $query->where('ts.is_chain_complete', 1)->select();

        $total = $countQuery->count();

        $data = array_map(function ($item) use ($total) {
            $item['percentage'] = round($item['full_chain_count'] / $total * 100, 2) . '%';
            return $item;
        }, $list);

        // 对数据进行排序（虽然你的查询中已经按照full_chain_count降序排列）
        usort($data, function ($a, $b) {
            return $b['full_chain_count'] <=> $a['full_chain_count'];
        });

        // 定义颜色列表
        $colors = ['#00ffff', '#00cfff', '#006ced', '#ffe000', '#ffa800', '#ff5b00', '#ff3000'];

        // 提取前5名项目数据，其余合并为“其它”
        $topProjects = array_slice($data, 0, 5);
        $otherProjects = array_slice($data, 5);

        $othersCount = 0;
        foreach ($otherProjects as $item) {
            $othersCount += $item['full_chain_count'];
        }

        // 组装trafficWay数据
        $trafficWay = [];
        foreach ($topProjects as $project) {
            $trafficWay[] = [
                'name' => $project['project_name'],
                'value' => $project['full_chain_count']
            ];
        }

        if ($othersCount > 0) {
            $trafficWay[] = ['name' => '其它', 'value' => $othersCount];
        }

        // 构建图例legendData（只取前5个真实项目名称，如果有“其它”也加上）
        $legendData = array_column($topProjects, 'project_name');
        if ($othersCount > 0) {
            $legendData[] = '其它';
        }

        // 最终返回数据
        return [
            'title' => '完整回收链条统计',
            'color' => $colors,
            'trafficWay' => $trafficWay,
            'legendData' => $legendData,
        ];
    }

    /**
     * 获取链条详情
     */
    public static function getChainDetail($rootTaskId)
    {
        $stat = Db::name('task_statistics')
            ->where('root_task_id', $rootTaskId)
            ->find();

        if ($stat) {
            $stat['collector_role_ids_array'] = StringArrayHelper::toArray($stat['collector_role_ids']);
            $stat['task_ids_array'] = StringArrayHelper::toArray($stat['task_ids']);
        }

        return $stat;
    }
}