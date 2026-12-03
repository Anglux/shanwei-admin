<?php

namespace app\admin\service;

use think\Log;

/**
 * Dashboard服务类
 * 处理仪表盘相关的所有业务逻辑
 */
class DashboardService
{
    private $permissionService;
    private $dataService;
    private $exportService;
    
    public function __construct($auth)
    {
        $this->permissionService = new PermissionService($auth);
        $this->dataService = new DataService($this->permissionService);
        $this->exportService = new ExportService();
    }
    
    /**
     * 获取筛选条件数据（省份、分类、角色）
     */
    public function getFilterData()
    {
        try {
            // 获取省份数据
            $province = $this->permissionService->getAuthorizedProvinces();
            
            // 获取分类数据并构建树形结构
            $category = $this->permissionService->getAuthorizedCategories();
            $categoryTree = $this->buildCategoryTree($category);
            
            // 获取角色数据
            $role = $this->permissionService->getAuthorizedRoles();
            
            return [
                'province' => $province,
                'category' => $categoryTree,
                'role' => $role
            ];
        } catch (\Exception $e) {
            Log::error('获取筛选条件数据失败: ' . $e->getMessage());
            return $this->getDefaultFilterData();
        }
    }
    
    /**
     * 获取仪表盘内容数据
     */
    public function getDashboardContent($request)
    {
        try {
            // 处理请求参数
            $params = $this->dataService->processParams($request);
            // 获取仪表盘数据
            $data = $this->dataService->getDashboardData($params);
            
            return $data;
        } catch (\Exception $e) {
            Log::error('获取仪表盘内容数据失败: ' . $e->getMessage());
            return $this->dataService->getDefaultDashboardData();
        }
    }
    
    /**
     * 导出Excel文件
     */
    public function exportExcel($request, $filename = null)
    {
        try {
            // 处理请求参数
            $params = $this->dataService->processParams($request);
            
            // 获取仪表盘数据
            $data = $this->dataService->getDashboardData($params);
            
            // 设置默认文件名
            if (empty($filename)) {
                $filename = '数据分析报告_' . date('YmdHis') . '.xlsx';
            }
            
            // 导出Excel
            $this->exportService->exportToExcel($data, $filename);
            
        } catch (\Exception $e) {
            Log::error('导出Excel失败: ' . $e->getMessage());
            throw new \Exception('导出失败: ' . $e->getMessage());
        }
    }
    
    /**
     * 清理用户相关缓存
     */
    public function clearUserCache($adminId = null)
    {
        $this->permissionService->clearPermissionCache($adminId);
    }
    
    /**
     * 构建分类树形结构
     */
    private function buildCategoryTree($category)
    {
        if (empty($category)) {
            return [];
        }
        
        // 将查询结果转换为关联数组
        $categoriesById = [];
        foreach ($category as $item) {
            $categoriesById[$item['id']] = [
                'id' => $item['id'], 
                'pid' => $item['pid'], 
                'name' => $item['name'], 
                'children' => []
            ];
        }
        
        // 构建树形结构
        $tree = [];
        foreach ($categoriesById as $categoryId => &$categoryItem) {
            if ($categoryItem['pid'] == 0) {
                // 顶级类别
                $tree[] = &$categoryItem;
            } else {
                // 子类别，添加到父级的children中
                if (isset($categoriesById[$categoryItem['pid']])) {
                    $categoriesById[$categoryItem['pid']]['children'][] = &$categoryItem;
                }
            }
        }
        unset($categoryItem);
        
        return $tree;
    }
    
    /**
     * 获取默认筛选数据
     */
    private function getDefaultFilterData()
    {
        return [
            'province' => [],
            'category' => [],
            'role' => []
        ];
    }
    
    /**
     * 获取服务状态信息
     */
    public function getServiceStatus()
    {
        return [
            'permission_service' => 'ok',
            'data_service' => 'ok',
            'export_service' => 'ok',
            'cache_enabled' => true,
            'service_version' => '1.0.0'
        ];
    }
    
    /**
     * 获取性能统计信息
     */
    public function getPerformanceStats()
    {
        return [
            'cache_hit_rate' => $this->dataService->getCacheHitRate(),
            'average_response_time' => $this->dataService->getAverageResponseTime(),
            'total_requests' => $this->dataService->getTotalRequests()
        ];
    }
}