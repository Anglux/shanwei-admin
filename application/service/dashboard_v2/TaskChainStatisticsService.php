<?php

namespace app\service\dashboard_v2;

use think\Db;
use tool\StringArrayHelper;

class TaskChainStatisticsService
{
    /**
     * 按任务链更新统计 - TP5.0兼容版本
     */
    public static function updateChainStatistics2($rootTaskId)
    {
        // 获取链条所有任务信息
        $chainTasks = Db::name('task')
            ->where('root_task_id', $rootTaskId)
            ->field('id, project_id, collector_role_id, is_chain, province_code, city_code, createtime, chain_time')
            ->order('createtime ASC')
            ->select();

        if (empty($chainTasks)) return;

        $firstTask = $chainTasks[0];
        $project = Db::name('project')
            ->where('id', $firstTask['project_id'])
            ->field('id, name, category_id, sub_category_id')
            ->find();

        // 提取角色ID集合和任务ID集合（逗号分隔）
        $roleIds = array_unique(array_column($chainTasks, 'collector_role_id'));
        $taskIds = array_column($chainTasks, 'id');

        $collectorRoleIdsStr = implode(',', $roleIds);
        $taskIdsStr = implode(',', $taskIds);

        // 统计上链情况
        $chainedTasks = array_filter($chainTasks, function ($task) {
            return $task['is_chain'] == 1;
        });

        $isChainComplete = count($chainedTasks) === count($chainTasks);
        $lastChainTime = $isChainComplete ? max(array_column($chainTasks, 'chain_time')) : null;

        $statData = [
            'root_task_id' => $rootTaskId,
            'project_id' => $firstTask['project_id'],
            'project_name' => $project['name'] ?? '',
            'province_code' => $firstTask['province_code'],
            'city_code' => $firstTask['city_code'],
            'collector_role_ids' => $collectorRoleIdsStr,
            'task_ids' => $taskIdsStr,
            'chain_task_count' => count($chainTasks),
            'chained_task_count' => count($chainedTasks),
            'is_chain_complete' => $isChainComplete ? 1 : 0,
            'category_id' => $project['category_id'] ?? null,
            'sub_category_id' => $project['sub_category_id'] ?? null,
            'stat_date' => date('Y-m-d', intval($firstTask['createtime'] / 1000)),
            'stat_month' => date('Y-m', intval($firstTask['createtime'] / 1000)),
            'stat_year' => date('Y', intval($firstTask['createtime'] / 1000)),
            'first_task_time' => $firstTask['createtime'],
            'last_chain_time' => $lastChainTime,
            'updatetime' => round(microtime(true) * 1000)
        ];

        // TP5.0兼容的插入或更新操作
        $existing = Db::name('task_statistics')
            ->where('root_task_id', $rootTaskId)
            ->find();

        if ($existing) {
            // 更新操作
            Db::name('task_statistics')
                ->where('root_task_id', $rootTaskId)
                ->update($statData);
        } else {
            // 插入操作
            $statData['createtime'] = round(microtime(true) * 1000);
            Db::name('task_statistics')
                ->insert($statData);
        }
    }

    /**
     * 批量插入或更新统计数据的辅助方法
     */
    public static function batchUpdateStatistics($statisticsData)
    {
        foreach ($statisticsData as $data) {
            $existing = Db::name('task_statistics')
                ->where('root_task_id', $data['root_task_id'])
                ->find();

            if ($existing) {
                Db::name('task_statistics')
                    ->where('root_task_id', $data['root_task_id'])
                    ->update($data);
            } else {
                if (!isset($data['createtime'])) {
                    $data['createtime'] = time();
                }
                Db::name('task_statistics')
                    ->insert($data);
            }
        }
    }

    /**
     * 批量初始化历史数据 - TP5.0版本
     */
    public static function initHistoryData()
    {
        // 获取所有有链条的任务
        $rootTaskIds = Db::name('task')
            ->where('root_task_id', '>', 0)
            ->group('root_task_id')
            ->column('root_task_id');

        $batchSize = 100;
        $total = count($rootTaskIds);
        $processed = 0;

        foreach (array_chunk($rootTaskIds, $batchSize) as $chunk) {
            $batchData = [];
            foreach ($chunk as $rootTaskId) {
                $batchData[] = self::prepareChainStatisticsData($rootTaskId);
                $processed++;
            }

            // 批量处理
            self::batchUpdateStatistics($batchData);

            // 输出进度
            echo "进度: {$processed}/{$total}\n";

            // 每批处理完后休息一下
            usleep(100000); // 0.1秒
        }
    }

    /**
     * 准备统计数据的辅助方法
     */
    private static function prepareChainStatisticsData($rootTaskId)
    {
        $chainTasks = Db::name('task')
            ->where('root_task_id', $rootTaskId)
            ->field('id, project_id, collector_role_id, is_chain, province_code, city_code, createtime, chain_time')
            ->order('createtime ASC')
            ->select();

        if (empty($chainTasks)) return null;

        $firstTask = $chainTasks[0];
        $project = Db::name('project')
            ->where('id', $firstTask['project_id'])
            ->field('id, name, category_id, sub_category_id')
            ->find();

        // 提取角色ID集合和任务ID集合
        $roleIds = array_unique(array_column($chainTasks, 'collector_role_id'));
        $taskIds = array_column($chainTasks, 'id');

        $collectorRoleIdsStr = implode(',', $roleIds);
        $taskIdsStr = implode(',', $taskIds);

        // 统计上链情况
        $chainedTasks = array_filter($chainTasks, function ($task) {
            return $task['is_chain'] == 1;
        });

        $isChainComplete = count($chainedTasks) === count($chainTasks);
        $lastChainTime = $isChainComplete ? max(array_column($chainTasks, 'chain_time')) : null;

        return [
            'root_task_id' => $rootTaskId,
            'project_id' => $firstTask['project_id'],
            'project_name' => $project['name'] ?? '',
            'province_code' => $firstTask['province_code'],
            'city_code' => $firstTask['city_code'],
            'collector_role_ids' => $collectorRoleIdsStr,
            'task_ids' => $taskIdsStr,
            'chain_task_count' => count($chainTasks),
            'chained_task_count' => count($chainedTasks),
            'is_chain_complete' => $isChainComplete ? 1 : 0,
            'category_id' => $project['category_id'] ?? null,
            'sub_category_id' => $project['sub_category_id'] ?? null,
            'stat_date' => date('Y-m-d', $firstTask['createtime']),
            'stat_month' => date('Y-m', $firstTask['createtime']),
            'stat_year' => date('Y', $firstTask['createtime']),
            'first_task_time' => $firstTask['createtime'],
            'last_chain_time' => $lastChainTime,
            'createtime' => time(),
            'updatetime' => time()
        ];
    }


    /**
     * 创建任务链统计记录（在创建第一个任务时调用）
     */
    public static function createChainStatistics($createData)
    {

        // 提取角色ID集合和任务ID集合（逗号分隔）
        $roleIds = array_unique($createData['collector_role_ids']);
        $taskIds = array_unique($createData['task_ids']);

        $createData['collector_role_ids'] = implode(',', $roleIds);
        $createData['task_ids'] = implode(',', $taskIds);

        $rootTaskId = $createData['root_task_id'];
        $currentTime = time();

        $statData = [
            'stat_date' => date('Y-m-d', $currentTime),
            'stat_month' => date('Y-m', $currentTime),
            'stat_year' => date('Y', $currentTime),
            'first_task_time' => $currentTime,
            'createtime' => $currentTime,
            'updatetime' => $currentTime
        ];

        $statData = array_merge($statData, $createData);

        // 检查是否已存在（防止重复创建）
        $existing = Db::name('task_statistics')
            ->where('root_task_id', $rootTaskId)
            ->find();

        if ($existing) {
            // 如果已存在，执行更新（可能是任务链有变动）
            Db::name('task_statistics')
                ->where('root_task_id', $rootTaskId)
                ->update($statData);
            return 'updated';
        } else {
            // 创建新记录
            Db::name('task_statistics')
                ->insert($statData);
            return 'created';
        }
    }

    /**
     * 更新任务链统计记录（在完成最后一个任务时调用）
     */
    public static function updateChainStatistics($rootTaskId)
    {
        $taskIds =  Db::name('task_statistics')
            ->where('root_task_id', $rootTaskId)
            ->value('task_ids');


        $chained_task_count = 0;
        $taskIdArray = self::parseTaskIds($taskIds);

        if (empty($taskIdArray)){
            return false;
        }

        $chained_task_count = Db::name('task')->whereIn('id', $taskIdArray)
            ->where('is_chain', 1)
            ->count();

        // 取$taskIds最后一个id的任务重量
        $lastTaskId = end($taskIdArray);
        $lastTaskWeight = Db::name('task')->where('id', $lastTaskId)->value('weight');

        $updateData = [
            'chained_task_count' => $chained_task_count,
            'is_chain_complete' => $chained_task_count == count($taskIdArray) ? 1 : 0,
            'last_chain_time' => time(),
            'last_task_weight' => $lastTaskWeight,
        ];

        // 执行更新
        $result = Db::name('task_statistics')
            ->where('root_task_id', $rootTaskId)
            ->update($updateData);

        return $result !== false;
    }

    /**
     * 解析任务ID字符串为数组
     */
    private static function parseTaskIds($taskIds)
    {
        if (is_array($taskIds)) {
            return array_filter($taskIds, function($id) {
                return is_numeric($id) && $id > 0;
            });
        }

        if (is_string($taskIds)) {
            $ids = explode(',', $taskIds);
            return array_filter($ids, function($id) {
                return is_numeric(trim($id)) && trim($id) > 0;
            });
        }

        return [];
    }

    /**
     * 检查任务链是否完整上链
     */
    public static function isChainComplete($rootTaskId)
    {
        $stat = Db::name('task_statistics')
            ->where('root_task_id', $rootTaskId)
            ->field('is_chain_complete, chain_task_count, chained_task_count')
            ->find();

        if (!$stat) return false;

        return $stat['is_chain_complete'] == 1;
    }

    /**
     * 获取任务链统计信息
     */
    public static function getChainStatistics($rootTaskId)
    {
        $stat = Db::name('task_statistics')
            ->where('root_task_id', $rootTaskId)
            ->find();

        if ($stat) {
            $stat['collector_role_ids_array'] = StringArrayHelper::toArray($stat['collector_role_ids']);
            $stat['task_ids_array'] = StringArrayHelper::toArray($stat['task_ids']);
        }

        return $stat;
    }
}