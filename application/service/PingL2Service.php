<?php

namespace app\service;

use think\Db;

/**
 * 上链次数统计
 * 左二
 */
class PingL2Service
{

    public static function getData($params)
    {
        // 1. 查询每个项目中 is_chain = 1 的任务数量
        $query = Db::name('task') // sw_task 表
        ->alias('t')
            ->join('sw_project p', 't.project_id = p.id')
            ->where('t.is_chain', '=', 1) // 只统计已上链的任务
            ->group('t.project_id')
            ->field('t.project_id, p.name as project_name, COUNT(*) as chain_count');
//            ->order('chain_count desc')
//            ->select();
        
        // 权限控制：非超管只能查看自己关联的项目
        if (!empty($params['admin_id'])) {
            $query->join('admin_project ap', 'p.id = ap.project_id and ap.admin_id = ' . intval($params['admin_id']));
        }
        
        // 定义条件映射
        $conditionMap = [
            'category_id' => ['p.category_id', '='],
            'sub_category_id' => ['p.sub_category_id', '='],
            'province_code' => ['t.province_code', '='],
            'role_id' => ['t.collector_role_id', '='],
        ];

        // 循环添加条件
        foreach ($conditionMap as $param => $fieldInfo) {
            if (isset($params[$param]) && $params[$param]) {
                $query->where($fieldInfo[0], $fieldInfo[1], $params[$param]);
            }
        }

        // 处理时间范围
        if (!empty($params['start_time']) && !empty($params['end_time'])) {
            $query->whereBetween('t.createtime', [
                intval($params['start_time']),
                intval($params['end_time'])
            ]);
        }

        $list = $query->order('chain_count desc')->select();

        // 2. 如果没有数据，返回空结构
        if (empty($list)) {
            return [
                'title' => '上链次数统计',
                'color' => ['#00ffff', '#00cfff', '#006ced', '#ffe000', '#ffa800', '#ff5b00', '#ff3000'],
                'trafficWay' => [],
                'legendData' => []
            ];
        }

        // 3. 计算总上链次数
        $total = array_sum(array_column($list, 'chain_count'));

        // 4. 只保留前 5 名，其余合并为“其它”
        $top5 = array_slice($list, 0, 5);
        $others = array_slice($list, 5);

        $othersCount = 0;
        foreach ($others as $item) {
            $othersCount += $item['chain_count'];
        }

        // 5. 组装 trafficWay 数据（用于 ECharts 饼图）
        $trafficWay = [];
        foreach ($top5 as $item) {
            $trafficWay[] = [
                'name' => $item['project_name'],
                'value' => (int)$item['chain_count']
            ];
        }

        // 如果“其它”有数据，加入
        if ($othersCount > 0) {
            $trafficWay[] = [
                'name' => '其它',
                'value' => $othersCount
            ];
        }

        // 6. 构建 legendData（图例）
        $legendData = array_column($top5, 'project_name');
        if ($othersCount > 0) {
            $legendData[] = '其它';
        }

        // 7. 返回最终数据
        return [
            'title' => '上链次数统计',
            'color' => ['#00ffff', '#00cfff', '#006ced', '#ffe000', '#ffa800', '#ff5b00', '#ff3000'],
            'trafficWay' => $trafficWay,
            'legendData' => $legendData,
        ];
    }
}