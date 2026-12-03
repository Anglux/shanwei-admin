<?php

/**
 * Dashboard Service层测试脚本
 * 用于验证新的Service层功能是否正常
 */

// 引入必要的文件
require_once __DIR__ . '/../service/DashboardService.php';
require_once __DIR__ . '/../service/PermissionService.php';
require_once __DIR__ . '/../service/DataService.php';
require_once __DIR__ . '/../service/ExportService.php';
require_once __DIR__ . '/../service/DashboardServiceTest.php';

// 模拟认证对象
class MockAuth
{
    public $id = 1;
    public $role = 'admin';
    
    public function check($permission)
    {
        return true; // 模拟管理员权限
    }
    
    public function getUserInfo()
    {
        return ['id' => $this->id, 'role' => $this->role];
    }
}

// 测试函数
echo "=== Dashboard Service层测试 ===\n";
echo "测试时间: " . date('Y-m-d H:i:s') . "\n\n";

try {
    // 创建认证对象
    $auth = new MockAuth();
    
    // 创建测试实例
    $tester = new DashboardServiceTest($auth);
    
    // 运行所有测试
    $results = $tester->runAllTests();
    
    echo "\n=== 详细测试结果 ===\n";
    foreach ($results as $result) {
        echo sprintf("测试: %-15s 结果: %-8s 消息: %s\n", 
            $result['test'], 
            $result['result'], 
            $result['message']
        );
    }
    
    // 获取性能统计
    echo "\n=== 性能统计 ===\n";
    $stats = $tester->getPerformanceStats();
    foreach ($stats as $key => $value) {
        echo sprintf("%-20s: %s\n", $key, $value);
    }
    
} catch (Exception $e) {
    echo "\n❌ 测试过程中发生错误:\n";
    echo "错误信息: " . $e->getMessage() . "\n";
    echo "错误文件: " . $e->getFile() . "\n";
    echo "错误行号: " . $e->getLine() . "\n";
    echo "错误追踪:\n" . $e->getTraceAsString() . "\n";
}

echo "\n=== 测试完成 ===\n";