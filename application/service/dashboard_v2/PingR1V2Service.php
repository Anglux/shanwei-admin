<?php

namespace app\service\dashboard_v2;

use think\Db;

/**
 * 上链总重占比统计 V2
 * 右二
 */
class PingR1V2Service
{
    public static function getData($params)
    {
        try {
            // 获取所有项目总重量 - 使用新的统计表
            $totalWeight = Db::name('task_statistics')
                ->alias('ts')
                ->join('sw_project p', 'ts.project_id = p.id')
                ->where('ts.last_task_weight', '>', 0)
                ->where('ts.project_name', '<>', '')
                ->where('ts.is_chain_complete', 1);

            // 权限控制：非超管只能查看自己关联的项目
            if (!empty($params['admin_id'])) {
                $totalWeight->join('admin_project ap', 'p.id = ap.project_id and ap.admin_id = ' . intval($params['admin_id']));
            }

            // 添加动态条件到总重量查询
            if (isset($params['category_id']) && $params['category_id']) {
                $totalWeight->where('ts.category_id', intval($params['category_id']));
            }

            if (isset($params['sub_category_id']) && $params['sub_category_id']) {
                $totalWeight->where('ts.sub_category_id', intval($params['sub_category_id']));
            }

            if (isset($params['province_code']) && $params['province_code']) {
                $totalWeight->where('ts.province_code', $params['province_code']);
            }

            if (isset($params['role_id']) && $params['role_id']) {
                $totalWeight->where("FIND_IN_SET('{$params['role_id']}', ts.collector_role_ids)");
            }

            // 时间范围条件
            if (!empty($params['start_time']) && !empty($params['end_time'])) {
                $totalWeight->whereBetween('ts.first_task_time', [
                    intval($params['start_time']),
                    intval($params['end_time'])
                ]);
            }

            $totalWeight = $totalWeight->sum('ts.last_task_weight');

            if ($totalWeight <= 0) {
                return [];
            }

            // 获取前8个项目统计 - 使用新的统计表
            $query = Db::name('task_statistics')
                ->alias('ts')
                ->join('sw_project p', 'ts.project_id = p.id')
                ->where('ts.last_task_weight', '>', 0)
                ->where('ts.is_chain_complete', 1)
                ->where('ts.project_name', '<>', '')
                ->field([
                    'ts.project_name',
                    'ts.project_id',
                    'SUM(ts.last_task_weight) as chain_weight',
                    'ROUND(SUM(ts.last_task_weight) * 100 / ' . $totalWeight . ', 2) as percentage'
                ])
                ->group('ts.project_id, ts.project_name')
                ->order('chain_weight DESC')
                ->limit(8);

            // 权限控制：非超管只能查看自己关联的项目
            if (!empty($params['admin_id'])) {
                $query->join('admin_project ap', 'p.id = ap.project_id and ap.admin_id = ' . intval($params['admin_id']));
            }

            // 添加动态条件
            if (isset($params['category_id']) && $params['category_id']) {
                $query->where('ts.category_id', intval($params['category_id']));
            }

            if (isset($params['sub_category_id']) && $params['sub_category_id']) {
                $query->where('ts.sub_category_id', intval($params['sub_category_id']));
            }

            if (isset($params['province_code']) && $params['province_code']) {
                $query->where('ts.province_code', $params['province_code']);
            }

            if (isset($params['role_id']) && $params['role_id']) {
                $query->where("FIND_IN_SET('{$params['role_id']}', ts.collector_role_ids)");
            }

            // 时间范围条件
            if (!empty($params['start_time']) && !empty($params['end_time'])) {
                $query->whereBetween('ts.first_task_time', [
                    intval($params['start_time']),
                    intval($params['end_time'])
                ]);
            }

            $projects = $query->select();

            $result = [];
            foreach ($projects as $project) {
                $result[] = [
                    'name' => $project['project_name'],
                    'value' => $project['percentage'],
//                    'chain_weight' => $project['chain_weight'] // 保留重量值，便于前端显示
                ];
            }

            return $result;

        } catch (\Exception $e) {
            \think\Log::error('上链重量占比统计失败: ' . $e->getMessage());
            return [];
        }
    }
}