<?php

namespace app\service;

use think\Db;
use app\service\WeightQueryService;

/**
 * 上链总重量统计
 * 右三
 */
class ZhuR1Service
{
    /**
     * 优化版本：使用公共重量查询服务，避免重复代码
     */
    public static function getChainWeightStatisticsOptimized($params)
    {
        try {
            // 使用公共重量查询服务获取城市维度的重量统计
            return WeightQueryService::getCityChainWeightStatistics($params);

        } catch (\Exception $e) {
            return [];
        }
    }
}