<?php

namespace app\service;

use think\Db;
use app\service\WeightQueryService;

/**
 * 上链总重占比统计
 * 右二
 */
class PingR1Service
{

    public static function getData($params)
    {
        return self::getTop8ChainWeightRatio($params);
    }

    /**
     * 获取前8个项目的上链重量占比统计
     * 返回格式: [['project_name' => '项目A', 'percentage' => 25.5], ...]
     */
    public static function getTop8ChainWeightRatio($params)
    {
        try {
            // 获取所有项目总重量（带权限控制）
            $totalWeight = WeightQueryService::getTotalChainWeight($params);

            if ($totalWeight <= 0) {
                return [];
            }

            // 使用链式操作构建查询
            $query = Db::name('project')
                ->alias('p')
                ->join('sw_task t1', 'p.id = t1.project_id AND t1.type = 1 AND t1.is_chain = 1')
                ->join('sw_task t3', 't1.root_task_id = t3.root_task_id AND t3.type = 3 AND t3.is_chain = 1 AND t3.weight > 0')
                ->where('p.deletetime', 'NULL')
                ->where('p.status', 'normal')
                ->field('p.name as project_name, COALESCE(SUM(t3.weight), 0) as chain_weight')
                ->group('p.id, p.name')
                ->having('chain_weight > 0')
                ->order('chain_weight DESC')
                ->limit(8);

            // 添加动态条件
            if (isset($params['category_id']) && $params['category_id']) {
                $query->where('p.category_id', intval($params['category_id']));
            }

            if (isset($params['sub_category_id']) && $params['sub_category_id']) {
                $query->where('p.sub_category_id', intval($params['sub_category_id']));
            }

            if (isset($params['province_code']) && $params['province_code']) {
                $query->where('t1.province_code', $params['province_code']);
            }

            if (isset($params['role_id']) && $params['role_id']) {
                $query->where('t1.collector_role_id', intval($params['role_id']));
            }

            // 时间范围条件
            if (!empty($params['start_time']) && !empty($params['end_time'])) {
                $query->whereBetween('t1.createtime', [
                    intval($params['start_time']),
                    intval($params['end_time'])
                ]);
            }

            // 权限控制：非超管只能查看自己关联的项目
            if (!empty($params['admin_id'])) {
                $query->join('admin_project ap', 'p.id = ap.project_id and ap.admin_id = ' . intval($params['admin_id']));
            }

            $projects = $query->select();

            $result = [];
            foreach ($projects as $project) {
                $percentage = ($project['chain_weight'] / $totalWeight) * 100;

                $result[] = [
                    'name' => $project['project_name'],
                    'value' => round($percentage, 2)
                ];
            }

            return $result;

        } catch (\Exception $e) {
            \think\Log::error('上链重量占比统计失败: ' . $e->getMessage());
            return [];
        }
    }
}