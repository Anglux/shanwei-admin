<?php

namespace app\service;

use think\Db;
use app\service\WeightQueryService;

/**
 * 中间区域顶部
 */
class MapTop1Service
{
    /**
     * 获取项目统计指标
     *
     * @return array 包含四个统计指标的数组
     */
    public static function getProjectStats($params)
    {
        // 1. 回收数据累计上链次数
        $blockchainCount = self::getBlockchainRecordCount($params);

        // 2. 完整回收链上链次数
        $completeChainCount = self::getCompleteChainCount($params);

        // 3. 回收产品累计上链重量
        $totalWeight = self::getTotalWeight($params);

        // 4. 整体回收链完整率占比
        $completionRate = self::getChainCompletionRate($params, $completeChainCount);

        return [
            'blockchain_count' => $blockchainCount,
            'complete_chain_count' => $completeChainCount,
            'total_weight' => $totalWeight,
            'completion_rate' => $completionRate
        ];
    }

    /**
     * 回收数据累计上链次数
     * 统计所有已完成采集并上链的任务数量
     */
    private static function getBlockchainRecordCount($params)
    {
        $query = Db::name('task')
            ->alias('task')
            ->whereNotNull('task.province_code')
            ->where('status', 2); //状态: 0=未开始, 1=待采集, 2=已采集

        // 添加where条件 - 统计已上链的任务数总和
        if (isset($params['province_code']) && $params['province_code'] !== '') {
            $query->where('task.province_code', $params['province_code']);
        }

        // 时间范围条件
        if (!empty($params['start_time']) && !empty($params['end_time'])) {
            $query->where('task.collection_time', 'BETWEEN', [intval($params['start_time']), intval($params['end_time'])]);
        }

        // 添加项目相关条件
        if (isset($params['category_id']) && $params['category_id'] !== '') {
            $query->where('task.category_id', intval($params['category_id']));
        }
        if (isset($params['sub_category_id']) && $params['sub_category_id'] !== '') {
            $query->where('task.sub_category_id', intval($params['sub_category_id']));
        }

        // 权限控制：非超管只能查看自己关联的项目
        if (!empty($params['admin_id'])) {
            $query->join('admin_project ap', 'task.project_id = ap.project_id')
                ->where('ap.admin_id', intval($params['admin_id']));
        }

        // 支持按角色ID筛选（使用FIND_IN_SET）
        if (!empty($params['role_id'])) {
            $query->where('task.collector_role_id', $params['role_id']);
        }

        // 获取所有符合条件的记录
        $totalCount = $query->count();

        return $totalCount;
    }

    /**
     * 完整回收链上链次数
     * 统计从源头到回收商都完成采集并上链的完整链条数量
     */
    private static function getCompleteChainCount($params)
    {
        // 使用新的统计数据表sw_task_statistics
        $query = Db::name('task_statistics')
            ->alias('ts')
            ->where('ts.is_chain_complete', 1); // 完整上链的链条

        // 添加where条件
        if (isset($params['province_code']) && $params['province_code'] !== '') {
            $query->where('ts.province_code', $params['province_code']);
        }

        // 时间范围条件
        if (!empty($params['start_time']) && !empty($params['end_time'])) {
            $query->where('ts.first_task_time', 'BETWEEN', [intval($params['start_time']), intval($params['end_time'])]);
        }

        // 添加项目相关条件
        if (isset($params['category_id']) && $params['category_id'] !== '') {
            $query->where('ts.category_id', intval($params['category_id']));
        }
        if (isset($params['sub_category_id']) && $params['sub_category_id'] !== '') {
            $query->where('ts.sub_category_id', intval($params['sub_category_id']));
        }

        // 权限控制：非超管只能查看自己关联的项目
        if (!empty($params['admin_id'])) {
            $query->join('admin_project ap', 'ts.project_id = ap.project_id')
                ->where('ap.admin_id', intval($params['admin_id']));
        }

        // 支持按角色ID筛选（使用FIND_IN_SET）
        if (!empty($params['role_id'])) {
            $query->where("FIND_IN_SET('{$params['role_id']}', ts.collector_role_ids)");
        }

        return $query->count();
    }

    /**
     * 回收产品累计上链重量
     * 使用公共重量查询服务，避免重复代码
     */
    private static function getTotalWeight($params)
    {
        // 使用公共重量查询服务获取累计回收重量
        return WeightQueryService::getTotalRecycledWeight($params);
    }

    /**
     * 整体回收链完整率占比
     * 完成整条回收链上链条数/当前项目所有回收链条数 *100%
     */
    private static function getChainCompletionRate($params, $completeChainCount)
    {
        // 使用新的统计数据表sw_task_statistics
        $query = Db::name('task_statistics')
            ->alias('ts');

        // 添加where条件
        if (isset($params['province_code']) && $params['province_code'] !== '') {
            $query->where('ts.province_code', $params['province_code']);
        }

        // 时间范围条件
        if (!empty($params['start_time']) && !empty($params['end_time'])) {
            $query->where('ts.first_task_time', 'BETWEEN', [intval($params['start_time']), intval($params['end_time'])]);
        }

        // 添加项目相关条件
        if (isset($params['category_id']) && $params['category_id'] !== '') {
            $query->where('ts.category_id', intval($params['category_id']));
        }
        if (isset($params['sub_category_id']) && $params['sub_category_id'] !== '') {
            $query->where('ts.sub_category_id', intval($params['sub_category_id']));
        }

        // 权限控制：非超管只能查看自己关联的项目
        if (!empty($params['admin_id'])) {
            $query->join('admin_project ap', 'ts.project_id = ap.project_id')
                ->where('ap.admin_id', intval($params['admin_id']));
        }

        // 支持按角色ID筛选（使用FIND_IN_SET）
        if (!empty($params['role_id'])) {
            $query->where("FIND_IN_SET('{$params['role_id']}', ts.collector_role_ids)");
        }

        $totalChains = $query->count();
        if ($totalChains == 0) {
            return '0%';
        }

        if ($completeChainCount > $totalChains) {
            $completeChainCount = $totalChains;
        }

        // 计算完整率
        $result = round(($completeChainCount / $totalChains) * 100, 2);

        // 返回百分比
        return $result . '%';
    }
}