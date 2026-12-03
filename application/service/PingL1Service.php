<?php

namespace app\service;

use think\Db;

/**
 * 完整回收链条数
 * 左一
 */
class PingL1Service
{

    public static function getData($params)
    {
        // 使用子查询构建器
        $subQuery = Db::name('task')
            ->alias('t')
            ->where('t.root_task_id', '>', 0)
            ->group('t.root_task_id, t.project_id')
            ->having('MIN(t.is_chain) = 1')
//            ->field('t.project_id, t.province_code, t.createtime, t.collector_role_id');
            ->field('t.project_id, MAX(t.province_code) as province_code, MAX(t.createtime) as createtime, MAX(t.collector_role_id) as collector_role_id');

        // 构建主查询
        $query = Db::table($subQuery->buildSql() . ' f')
            ->join('sw_project p', 'f.project_id = p.id')
            ->field('f.project_id, p.name AS project_name, COUNT(*) AS full_chain_count')
            ->group('f.project_id')
            ->order('full_chain_count DESC');

        // 动态添加条件
        $conditions = [
            'category_id' => ['p.category_id', '='],
            'sub_category_id' => ['p.sub_category_id', '='],
            'province_code' => ['f.province_code', '='],
            'role_id' => ['f.collector_role_id', '='],
        ];

        foreach ($conditions as $param => $fieldInfo) {
            if (isset($params[$param]) && $params[$param]) {
                $query->where($fieldInfo[0], $fieldInfo[1], $params[$param]);
            }
        }

        // 时间范围条件
        if (!empty($params['start_time']) && !empty($params['end_time'])) {
            $query->whereBetween('f.createtime', [
                intval($params['start_time']),
                intval($params['end_time'])
            ]);
        }

        // 权限控制：非超管只能查看自己关联的项目
        if (!empty($params['admin_id'])) {
            $query->join('admin_project ap', 'f.project_id = ap.project_id and ap.admin_id = ' . intval($params['admin_id']));
        }

        $list = $query->select();

        // 3. 计算总数和百分比
        $total = array_sum(array_column($list, 'full_chain_count'));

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
}