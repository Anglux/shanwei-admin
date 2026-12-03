<?php

namespace app\service\dashboard_v2;

use think\Db;

class TaskChainService
{
    /**
     * 任务上链成功回调 - TP5.0版本
     */
    public static function onChainSuccess($taskId)
    {
        $task = Db::name('task')->where('id', $taskId)->find();
        if (!$task || $task['root_task_id'] == 0) return;

        // 更新该任务链的统计信息
        TaskChainStatisticsService::updateChainStatistics($task['root_task_id']);
    }

    /**
     * 新任务创建时的处理 - TP5.0版本
     */
    public static function onTaskCreated($taskId)
    {
        $task = Db::name('task')->where('id', $taskId)->find();
        if (!$task) return;

        // 如果是链条任务，更新统计
        if ($task['root_task_id'] > 0) {
            TaskChainStatisticsService::updateChainStatistics($task['root_task_id']);
        }
    }

    /**
     * 批量任务上链处理
     */
    public static function batchOnChainSuccess($taskIds)
    {
        $tasks = Db::name('task')
            ->where('id', 'in', $taskIds)
            ->field('id, root_task_id')
            ->select();

        $rootTaskIds = array_unique(array_column($tasks, 'root_task_id'));

        foreach ($rootTaskIds as $rootTaskId) {
            if ($rootTaskId > 0) {
                TaskChainStatisticsService::updateChainStatistics($rootTaskId);
            }
        }
    }
}