<?php

namespace app\admin\service;

use think\Cache;
use think\Log;

/**
 * 数据服务类
 * 处理所有数据查询、缓存和业务逻辑
 */
class DataService
{
    private $permissionService;
    private $cacheTime = 300; // 5分钟缓存

    public function __construct(PermissionService $permissionService)
    {
        $this->permissionService = $permissionService;
    }

    /**
     * 处理请求参数
     */
    public function processParams($request)
    {
        try {
            $params = $request->only([
                'date_type', 'date', 'province_code',
                'category_id', 'sub_category_id', 'role_id'
            ]);

            // 处理日期参数
            list($startTime, $endTime) = $this->getDateRange($params);
            $params['start_time'] = $startTime;
            $params['end_time'] = $endTime;

            // 添加权限控制参数
            if (!$this->permissionService->isSuperAdmin()) {
                $adminId = $this->permissionService->getAdminId();
                if ($adminId) {
                    $params['admin_id'] = $adminId;
                }
            }

            return $params;
        } catch (\Exception $e) {
            Log::error('参数处理失败: ' . $e->getMessage());
            return $this->getDefaultParams();
        }
    }

    /**
     * 获取仪表盘所有数据
     */
    public function getDashboardData($params)
    {
//        return $this->generateDashboardData($params);
        $cacheKey = $this->generateCacheKey('dashboard', $params);

        return Cache::remember($cacheKey, function() use ($params) {
            return $this->generateDashboardData($params);
        }, $this->cacheTime);
    }

    /**
     * 生成仪表盘数据
     */
    private function generateDashboardData($params)
    {
        $data = [];
        try {
            // 并行处理数据获取，提高性能
            $promises = [
                'pingL1' => function () use ($params) {
                    return $this->getPingL1Data($params);
                },
                'pingL2' => function () use ($params) {
                    return $this->getPingL2Data($params);
                },
                'pingR1' => function () use ($params) {
                    return $this->getPingR1Data($params);
                },
                'zhuL1' => function () use ($params) {
                    return $this->getZhuL1Data($params);
                },
                'zhuR1' => function () use ($params) {
                    return $this->getZhuR1Data($params);
                },
                'zhuR2' => function () use ($params) {
                    return $this->getZhuR2Data($params);
                },
                'zhuR3' => function () use ($params) {
                    return $this->getZhuR3Data($params);
                },
                'top1' => function () use ($params) {
                    return $this->getTop1Data($params);
                },
                'map' => function () use ($params) {
                    return $this->getMapData($params);
                },
                'mapTop1' => function () use ($params) {
                    return $this->getMapTop1Data($params);
                },
            ];

            foreach ($promises as $key => $callback) {
                $data[$key] = $this->safeExecute($callback, $this->getDefaultData($key));
            }

            return $data;
        } catch (\Exception $e) {
            Log::error('生成仪表盘数据失败: ' . $e->getMessage());
            return $this->getDefaultDashboardData();
        }
    }

    /**
     * 获取PingL1数据（完整回收链条数）
     */
    private function getPingL1Data($params)
    {
        return $this->callService('app\service\dashboard_v2\PingL1V2Service', 'getData', $params);
    }

    /**
     * 获取PingL2数据（回收数据上链次数）
     */
    private function getPingL2Data($params)
    {
        return $this->callService('app\service\PingL2Service', 'getData', $params);
    }

    /**
     * 获取PingR1数据（上链总重占比统计）
     */
    private function getPingR1Data($params)
    {
        $trafficWay = $this->callService('app\service\dashboard_v2\PingR1V2Service', 'getData', $params);

        return [
            'title' => '上链总重占比统计',
            'color' => ['#00ffff', '#00cfff', '#006ced', '#ffe000', '#ffa800', '#ff5b00', '#ff3000'],
            'trafficWay' => $trafficWay,
            'legendData' => array_column($trafficWay, 'name'),
        ];
    }

    /**
     * 获取ZhuL1数据（各地区的项目上链次数）
     */
    private function getZhuL1Data($params)
    {
        $result = $this->callService('app\service\ZhuL1Service', 'getChainStatisticsOptimized', $params);

        return [
            'category' => $result['city'] ?? [],
            'completion_rate' => $result['completion_rate'] ?? [],
            'completed_tasks' => $result['completed_tasks'] ?? [],
            'pending_tasks' => $result['pending_tasks'] ?? [],
            'title' => '各地区的项目上链次数',
        ];
    }

    /**
     * 获取ZhuR1数据（上链总重量统计）
     */
    private function getZhuR1Data($params)
    {
        $result = $this->callService(
            'app\service\ZhuR1Service',
            'getChainWeightStatisticsOptimized',
            $params
        );

        return [
            'title' => '上链总重量统计',
            'category' => $result['city'] ?? [],
            'barData' => $result['average_line'] ?? [],
            'lineData' => $result['total_weight'] ?? [],
            'legendData' => ['累计上链总重量', '平均线']
        ];
    }

    /**
     * 获取ZhuR2数据（回收完整率联合统计）
     */
    private function getZhuR2Data($params)
    {
        $result = $this->callService('app\service\ZhuR2Service', 'getRecycleChainStatistics', $params);

        return [
            'title' => '回收完整率联合统计趋势图',
            'category' => $result['time_periods'] ?? [],
            'barData' => $result['completion_rates'] ?? [],
            'lineData' => $result['chain_counts'] ?? [],
        ];
    }

    /**
     * 获取ZhuR3数据（上链总重量统计）
     */
    private function getZhuR3Data($params)
    {
        $result = $this->callService('app\service\ZhuR3Service', 'getChainWeightStatistics', $params);

        return [
            'category' => $result['time_periods'] ?? [],
            'barData' => $result['chain_weights'] ?? [],
            'title' => '上链总重量统计',
        ];
    }

    /**
     * 获取Top1数据（分析雷达图）
     */
    private function getTop1Data($params)
    {
        list($completionCount, $completionScore) = $this->callService(
            'app\service\dashboard_v3\CompletionScoreService',
            'getCompletionScore',
            $params
        );
        list($chainCount, $chainedTasks, $chainedNodes) = $this->callService(
            'app\service\dashboard_v3\ChainOperationScoreService',
            'getChainOperationScore',
            $params
        );
        list($chainNodeCount, $completedNodes) = $this->callService(
            'app\service\dashboard_v3\CollectionNodeScoreService',
            'getCollectionNodeScore',
            $params
        );
        list($chainTimeCount, $chainTimeData) = $this->callService(
            'app\service\dashboard_v3\ChainCompletionTimeScoreService',
            'getChainCompletionTimeScore',
            $params
        );
        list($totalWeightCount, $totalWeightData) = $this->callService(
            'app\service\dashboard_v3\SimpleWeightScoreService',
            'getSimpleWeightScore',
            $params
        );

        return [
            'title' => '分析雷达图',
            'legendData' => [],
            'categories' => ['回收完整率', '回收数据上链次数', '回收链路采集节点数', '完整回收链上链所需时间', '累计回收重量'],
            'indicatorMax' => [$completionCount, $chainCount, $chainNodeCount, $chainTimeCount, $totalWeightCount],
            'indicator' => [
                ['text' => '回收完整率（' . $completionScore . '%）', 'max' => 100],
                ['text' => '回收数据上链次数（' . $chainedTasks . '次）', 'max' => 100],
                ['text' => '回收链路采集节点数（' . $completedNodes . '个）', 'max' => 100],
                ['text' => '完整回收链上链所需时间（' . $chainTimeData . '天）', 'max' => 100],
                ['text' => '累计回收重量（' . $totalWeightData . 'KG）', 'max' => 100],
            ],
            'colors' => ['#4A99FF']
        ];
    }

    /**
     * 获取Map数据（地图数据）
     */
    private function getMapData($params)
    {
        return $this->callService('app\service\dashboard_v2\MapV2Service', 'getProvinceStatsBest', $params);
    }

    /**
     * 获取MapTop1数据（地图顶部统计）
     */
    private function getMapTop1Data($params)
    {
        return $this->callService('app\service\MapTop1Service', 'getProjectStats', $params);
    }

    /**
     * 调用服务类方法
     */
    private function callService($serviceClass, $method, $params)
    {
        try {
            if (!class_exists($serviceClass)) {
                Log::error("服务类不存在: {$serviceClass}");
                return [];
            }

            $service = new $serviceClass();
            if (!method_exists($service, $method)) {
                Log::error("服务方法不存在: {$serviceClass}::{$method}");
                return [];
            }

            return $service->$method($params);
        } catch (\Exception $e) {
            Log::error("服务调用失败: {$serviceClass}::{$method} - " . $e->getMessage());
            return [];
        }
    }

    /**
     * 处理日期范围
     */
    private function getDateRange($params)
    {
        $dateType = $params['date_type'] ?? '';
        $date = $params['date'] ?? '';

        if (empty($dateType) || empty($date)) {
            return [0, 0];
        }

        $timestamp = strtotime($date);
        if ($timestamp === false) {
            return [0, 0];
        }

        return $this->calculateDateRange($dateType, $timestamp);
    }

    /**
     * 计算日期范围
     */
    private function calculateDateRange($dateType, $timestamp)
    {
        switch ($dateType) {
            case 'day':
                return [
                    strtotime('today', $timestamp),
                    strtotime('tomorrow', $timestamp) - 1
                ];

            case 'week':
                return [
                    strtotime('this week', $timestamp),
                    strtotime('next week', $timestamp) - 1
                ];

            case 'month':
                return [
                    strtotime('first day of this month', $timestamp),
                    strtotime('first day of next month', $timestamp) - 1
                ];

            case 'year':
                return [
                    strtotime('first day of january this year', $timestamp),
                    strtotime('first day of january next year', $timestamp) - 1
                ];

            default:
                return [0, 0];
        }
    }

    /**
     * 生成缓存键
     */
    private function generateCacheKey($prefix, $params)
    {
        $adminId = $this->permissionService->isSuperAdmin() ? 'super' : $this->permissionService->getAdminId();
        return "{$prefix}_{$adminId}_" . md5(json_encode($params));
    }

    /**
     * 安全执行回调函数
     */
    private function safeExecute($callback, $default = null)
    {
        try {
            return $callback();
        } catch (\Exception $e) {
            Log::error('数据获取失败: ' . $e->getMessage());
            return $default;
        }
    }

    /**
     * 获取默认参数
     */
    private function getDefaultParams()
    {
        return [
            'date_type' => 'day',
            'date' => date('Y-m-d'),
            'start_time' => strtotime('today'),
            'end_time' => strtotime('tomorrow') - 1,
        ];
    }

    /**
     * 获取默认数据
     */
    private function getDefaultData($key)
    {
        $defaults = [
            'pingL1' => ['trafficWay' => [], 'title' => '完整回收链条数'],
            'pingL2' => ['trafficWay' => [], 'title' => '回收数据上链次数'],
            'pingR1' => ['trafficWay' => [], 'title' => '上链总重占比统计'],
            'zhuL1' => ['city' => [], 'completion_rate' => [], 'completed_tasks' => [], 'pending_tasks' => []],
            'zhuR1' => ['city' => [], 'total_weight' => [], 'average_line' => []],
            'zhuR2' => ['category' => [], 'barData' => [], 'lineData' => []],
            'zhuR3' => ['category' => [], 'barData' => []],
            'top1' => ['categories' => [], 'indicatorMax' => [], 'indicator' => []],
            'map' => ['fullMapData' => [], 'currentMapData' => [], 'name' => '', 'level' => '', 'cityCode' => ''],
            'mapTop1' => ['blockchain_count' => 0, 'complete_chain_count' => 0, 'total_weight' => 0, 'completion_rate' => 0],
        ];

        return $defaults[$key] ?? [];
    }

    /**
     * 获取默认仪表盘数据
     */
    public function getDefaultDashboardData()
    {
        return [
            'pingL1' => $this->getDefaultData('pingL1'),
            'pingL2' => $this->getDefaultData('pingL2'),
            'pingR1' => $this->getDefaultData('pingR1'),
            'zhuL1' => $this->getDefaultData('zhuL1'),
            'zhuR1' => $this->getDefaultData('zhuR1'),
            'zhuR2' => $this->getDefaultData('zhuR2'),
            'zhuR3' => $this->getDefaultData('zhuR3'),
            'top1' => $this->getDefaultData('top1'),
            'map' => $this->getDefaultData('map'),
            'mapTop1' => $this->getDefaultData('mapTop1'),
        ];
    }
}