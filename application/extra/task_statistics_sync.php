<?php

// 任务统计数据同步配置
return [
    // 定时任务配置
    'task_statistics_sync' => [
        // 是否启用自动同步
        'enabled' => true,
        
        // 同步时间间隔（秒）
        'sync_interval' => 3600, // 1小时
        
        // 批处理大小
        'batch_size' => 100,
        
        // 最大执行时间（秒）
        'max_execution_time' => 300, // 5分钟
        
        // 错误重试次数
        'retry_times' => 3,
        
        // 重试间隔（秒）
        'retry_interval' => 60,
        
        // 日志配置
        'log' => [
            'enabled' => true,
            'level' => 'info', // debug, info, warning, error
            'file' => 'task_statistics_sync.log',
        ],
        
        // 性能监控
        'monitor' => [
            'enabled' => true,
            'slow_query_threshold' => 2.0, // 慢查询阈值（秒）
        ],
        
        // 数据验证
        'validation' => [
            'check_data_integrity' => true, // 检查数据完整性
            'check_chain_consistency' => true, // 检查链条一致性
        ],
        
        // 修复模式配置
        'repair_mode' => [
            'enabled' => true,
            'schedule' => '0 2 * * 1', // 每周一凌晨2点执行
            'max_age' => 30, // 重新计算30天内的数据
        ],
    ],
];