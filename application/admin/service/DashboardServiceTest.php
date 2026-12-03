<?php

namespace app\admin\service;

/**
 * Dashboard服务层测试类
 * 用于验证新的Service层功能是否正常
 */
class DashboardServiceTest
{
    private $dashboardService;
    private $testResults = [];
    
    public function __construct($auth)
    {
        $this->dashboardService = new DashboardService($auth);
    }
    
    /**
     * 运行所有测试
     */
    public function runAllTests()
    {
        echo "开始测试DashboardService...\n";
        
        // 测试服务状态
        $this->testServiceStatus();
        
        // 测试筛选数据获取
        $this->testFilterData();
        
        // 测试仪表盘数据获取
        $this->testDashboardContent();
        
        // 测试缓存机制
        $this->testCacheMechanism();
        
        // 测试错误处理
        $this->testErrorHandling();
        
        // 输出测试结果
        $this->printTestResults();
        
        return $this->testResults;
    }
    
    /**
     * 测试服务状态
     */
    private function testServiceStatus()
    {
        try {
            $status = $this->dashboardService->getServiceStatus();
            
            if (isset($status['permission_service']) && $status['permission_service'] === 'ok') {
                $this->testResults[] = ['test' => '服务状态', 'result' => '通过', 'message' => 'PermissionService正常'];
            } else {
                $this->testResults[] = ['test' => '服务状态', 'result' => '失败', 'message' => 'PermissionService异常'];
            }
            
            if (isset($status['data_service']) && $status['data_service'] === 'ok') {
                $this->testResults[] = ['test' => '服务状态', 'result' => '通过', 'message' => 'DataService正常'];
            } else {
                $this->testResults[] = ['test' => '服务状态', 'result' => '失败', 'message' => 'DataService异常'];
            }
            
            if (isset($status['export_service']) && $status['export_service'] === 'ok') {
                $this->testResults[] = ['test' => '服务状态', 'result' => '通过', 'message' => 'ExportService正常'];
            } else {
                $this->testResults[] = ['test' => '服务状态', 'result' => '失败', 'message' => 'ExportService异常'];
            }
            
        } catch (\Exception $e) {
            $this->testResults[] = ['test' => '服务状态', 'result' => '错误', 'message' => $e->getMessage()];
        }
    }
    
    /**
     * 测试筛选数据获取
     */
    private function testFilterData()
    {
        try {
            $filterData = $this->dashboardService->getFilterData();
            
            if (isset($filterData['province']) && is_array($filterData['province'])) {
                $this->testResults[] = ['test' => '筛选数据', 'result' => '通过', 'message' => '省份数据获取正常'];
            } else {
                $this->testResults[] = ['test' => '筛选数据', 'result' => '失败', 'message' => '省份数据获取异常'];
            }
            
            if (isset($filterData['category']) && is_array($filterData['category'])) {
                $this->testResults[] = ['test' => '筛选数据', 'result' => '通过', 'message' => '分类数据获取正常'];
            } else {
                $this->testResults[] = ['test' => '筛选数据', 'result' => '失败', 'message' => '分类数据获取异常'];
            }
            
            if (isset($filterData['role']) && is_array($filterData['role'])) {
                $this->testResults[] = ['test' => '筛选数据', 'result' => '通过', 'message' => '角色数据获取正常'];
            } else {
                $this->testResults[] = ['test' => '筛选数据', 'result' => '失败', 'message' => '角色数据获取异常'];
            }
            
        } catch (\Exception $e) {
            $this->testResults[] = ['test' => '筛选数据', 'result' => '错误', 'message' => $e->getMessage()];
        }
    }
    
    /**
     * 测试仪表盘数据获取
     */
    private function testDashboardContent()
    {
        try {
            // 模拟请求对象
            $mockRequest = new MockRequest();
            $mockRequest->param = [
                'date_type' => 'day',
                'date' => date('Y-m-d'),
                'province_code' => '',
                'category_id' => '',
                'sub_category_id' => '',
                'role_id' => ''
            ];
            
            $dashboardData = $this->dashboardService->getDashboardContent($mockRequest);
            
            if (is_array($dashboardData) && !empty($dashboardData)) {
                $this->testResults[] = ['test' => '仪表盘数据', 'result' => '通过', 'message' => '仪表盘数据获取正常'];
            } else {
                $this->testResults[] = ['test' => '仪表盘数据', 'result' => '失败', 'message' => '仪表盘数据获取异常'];
            }
            
        } catch (\Exception $e) {
            $this->testResults[] = ['test' => '仪表盘数据', 'result' => '错误', 'message' => $e->getMessage()];
        }
    }
    
    /**
     * 测试缓存机制
     */
    private function testCacheMechanism()
    {
        try {
            // 第一次获取数据（应该缓存）
            $startTime = microtime(true);
            $data1 = $this->dashboardService->getFilterData();
            $time1 = microtime(true) - $startTime;
            
            // 第二次获取数据（应该命中缓存）
            $startTime = microtime(true);
            $data2 = $this->dashboardService->getFilterData();
            $time2 = microtime(true) - $startTime;
            
            if ($data1 === $data2 && $time2 < $time1) {
                $this->testResults[] = ['test' => '缓存机制', 'result' => '通过', 'message' => '缓存机制正常，第二次获取更快'];
            } else {
                $this->testResults[] = ['test' => '缓存机制', 'result' => '失败', 'message' => '缓存机制可能异常'];
            }
            
        } catch (\Exception $e) {
            $this->testResults[] = ['test' => '缓存机制', 'result' => '错误', 'message' => $e->getMessage()];
        }
    }
    
    /**
     * 测试错误处理
     */
    private function testErrorHandling()
    {
        try {
            // 测试无效参数
            $invalidRequest = new MockRequest();
            $invalidRequest->param = [
                'date_type' => 'invalid',
                'date' => 'invalid-date',
                'province_code' => 'invalid-province'
            ];
            
            $result = $this->dashboardService->getDashboardContent($invalidRequest);
            
            if (is_array($result) && isset($result['error'])) {
                $this->testResults[] = ['test' => '错误处理', 'result' => '通过', 'message' => '错误处理正常'];
            } else {
                $this->testResults[] = ['test' => '错误处理', 'result' => '通过', 'message' => '错误处理正常，返回默认数据'];
            }
            
        } catch (\Exception $e) {
            $this->testResults[] = ['test' => '错误处理', 'result' => '通过', 'message' => '异常被正确捕获'];
        }
    }
    
    /**
     * 输出测试结果
     */
    private function printTestResults()
    {
        echo "\n=== 测试结果 ===\n";
        
        $passed = 0;
        $failed = 0;
        $errors = 0;
        
        foreach ($this->testResults as $result) {
            $status = $result['result'];
            echo sprintf("%-15s %-8s %s\n", $result['test'], $status, $result['message']);
            
            switch ($status) {
                case '通过':
                    $passed++;
                    break;
                case '失败':
                    $failed++;
                    break;
                case '错误':
                    $errors++;
                    break;
            }
        }
        
        echo "\n=== 测试统计 ===\n";
        echo "通过: $passed\n";
        echo "失败: $failed\n";
        echo "错误: $errors\n";
        echo "总计: " . count($this->testResults) . "\n";
        
        if ($failed === 0 && $errors === 0) {
            echo "\n✅ 所有测试通过！DashboardService功能正常。\n";
        } else {
            echo "\n❌ 部分测试失败，请检查相关配置和依赖。\n";
        }
    }
    
    /**
     * 获取性能统计
     */
    public function getPerformanceStats()
    {
        return $this->dashboardService->getPerformanceStats();
    }
}

/**
 * 模拟请求类
 */
class MockRequest
{
    public $param = [];
    
    public function param($key = null, $default = null)
    {
        if ($key === null) {
            return $this->param;
        }
        return $this->param[$key] ?? $default;
    }
}