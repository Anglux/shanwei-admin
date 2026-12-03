<?php

namespace app\command;

use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;
use think\Db;
use think\Log;

/**
 * 创建缺失的统计数据
 * 检查sw_task表中存在但sw_task_statistics表中缺失的root_task_id数据
 * 只处理root_task_id = id的主任务
 */
class CreateMissingStatistics extends Command
{
    protected function configure()
    {
        $this->setName('task:create-missing-statistics')
            ->addOption('project', 'p', Option::VALUE_OPTIONAL, '指定项目ID', null)
            ->addOption('dry-run', null, Option::VALUE_NONE, '试运行模式，只显示不创建')
            ->addOption('batch-size', 'b', Option::VALUE_OPTIONAL, '批量处理大小', 100)
            ->setDescription('创建缺失的统计数据，基于sw_task表的root_task_id');
    }

    protected function execute(Input $input, Output $output)
    {
        $projectId = $input->getOption('project');
        $dryRun = $input->hasOption('dry-run');
        $batchSize = (int)$input->getOption('batch-size');

        $output->writeln('<info>开始创建缺失的统计数据...</info>');
        
        if ($dryRun) {
            $output->writeln('<comment>试运行模式：只显示统计结果，不创建数据</comment>');
        }

        try {
            // 查找sw_task表中存在但sw_task_statistics表中缺失的root_task_id
            // 只处理root_task_id = id的主任务
            $query = Db::name('task')
                ->alias('t')
                ->where('t.id', 'exp', '= t.root_task_id')  // root_task_id = id 的主任务
                ->whereNotExists(function($query) {
                    $query->table('sw_task_statistics')
                        ->where('root_task_id = t.id');
                });

            if ($projectId) {
                $query->where('t.project_id', $projectId);
            }

            $missingTasks = $query->field('t.id, t.project_id, t.createtime, t.province, t.city, t.region, t.province_code, t.city_code, t.region_code, t.weight')
                ->order('t.id', 'asc')
                ->limit(100)
                ->select();

            if (empty($missingTasks)) {
                $output->writeln('<comment>没有找到需要创建统计数据的缺失记录</comment>');
                return;
            }

            $output->writeln(sprintf('找到 %d 个需要创建统计数据的缺失记录', count($missingTasks)));

            $createdCount = 0;
            $skippedCount = 0;
            $batchData = [];

            // 批量获取项目信息
            $projectIds = array_unique(array_column($missingTasks, 'project_id'));
            $projects = Db::name('project')
                ->whereIn('id', $projectIds)
                ->field('id, name, category_id, sub_category_id')
                ->select();
            $projectMap = array_column($projects, null, 'id');

            // 批量获取任务链信息
            $rootTaskIds = array_column($missingTasks, 'id');
            $chainTasks = Db::name('task')
                ->whereIn('root_task_id', $rootTaskIds)
                ->field('id, root_task_id, project_id, collector_role_id, is_chain, province_code, city_code, region_code, createtime, chain_time, status, weight')
                ->order('createtime ASC')
                ->select();

            // 按root_task_id分组任务链数据
            $chainTaskMap = [];
            foreach ($chainTasks as $task) {
                $chainTaskMap[$task['root_task_id']][] = $task;
            }

            foreach ($missingTasks as $task) {
                $taskId = $task['id'];
                $projectId = $task['project_id'];
                $createtime = $task['createtime'];
                $project = $projectMap[$projectId] ?? null;
                $chainTasks = $chainTaskMap[$taskId] ?? [];
                
                if (!$project) {
                    $output->writeln(sprintf('<comment>跳过 root_task_id=%d，项目信息不存在</comment>', $taskId));
                    $skippedCount++;
                    continue;
                }

                if (empty($chainTasks)) {
                    $output->writeln(sprintf('<comment>跳过 root_task_id=%d，任务链数据不存在</comment>', $taskId));
                    $skippedCount++;
                    continue;
                }

                // 获取统计日期（创建日期的日期部分）
                $statDate = date('Y-m-d', $createtime);
                $statMonth = date('Y-m', $createtime);
                $statYear = date('Y', $createtime);

                // 提取角色ID集合和任务ID集合
                $roleIds = array_unique(array_column($chainTasks, 'collector_role_id'));
                $taskIds = array_column($chainTasks, 'id');
                $collectorRoleIdsStr = implode(',', $roleIds);
                $taskIdsStr = implode(',', $taskIds);

                // 统计上链情况
                $chainedTasks = array_filter($chainTasks, function ($task) {
                    return $task['is_chain'] == 1;
                });

                // 统计已采集的任务数量（status=2）
                $collectedTasks = array_filter($chainTasks, function ($task) {
                    return $task['status'] == 2;
                });

                $isChainComplete = count($chainedTasks) === count($chainTasks) ? 1 : 0;
                $lastChainTime = $isChainComplete ? max(array_column($chainTasks, 'chain_time')) : null;

                // 获取第一个任务的地理位置信息
                $firstTask = $chainTasks[0];
                $provinceCode = $firstTask['province_code'] ?? $task['province_code'];
                $cityCode = $firstTask['city_code'] ?? $task['city_code'];
                $regionCode = $firstTask['region_code'] ?? $task['region_code'];

                // 获取最后一个任务的重量
                $lastTask = end($chainTasks);
                $lastTaskWeight = $lastTask['weight'] ?? $task['weight'];

                $statData = [
                    'root_task_id' => $taskId,
                    'project_id' => $projectId,
                    'project_name' => $project['name'] ?? '',
                    'province_code' => $provinceCode,
                    'city_code' => $cityCode,
                    'region_code' => $regionCode,
                    'province' => $task['province'] ?? '',
                    'city' => $task['city'] ?? '',
                    'region' => $task['region'] ?? '',
                    'collector_role_ids' => $collectorRoleIdsStr,
                    'task_ids' => $taskIdsStr,
                    'chain_task_count' => count($chainTasks),
                    'chained_task_count' => count($chainedTasks),
                    'collected_task_count' => count($collectedTasks),
                    'is_chain_complete' => $isChainComplete,
                    'category_id' => $project['category_id'] ?? null,
                    'sub_category_id' => $project['sub_category_id'] ?? null,
                    'last_task_weight' => $lastTaskWeight,
                    'stat_date' => $statDate,
                    'stat_month' => $statMonth,
                    'stat_year' => $statYear,
                    'first_task_time' => $createtime,
                    'last_chain_time' => $lastChainTime,
                    'createtime' => time(),
                    'updatetime' => time()
                ];

                if ($dryRun) {
                    $output->writeln(sprintf(
                        '<info>试运行：将创建 root_task_id=%d 的统计记录 [项目:%s, 任务数:%d, 上链数:%d, 采集数:%d, 完整上链:%d]</info>',
                        $taskId,
                        $statData['project_name'],
                        $statData['chain_task_count'],
                        $statData['chained_task_count'],
                        $statData['collected_task_count'],
                        $statData['is_chain_complete']
                    ));
                } else {
                    $batchData[] = $statData;
                    
                    // 批量插入
                    if (count($batchData) >= $batchSize) {
                        $this->batchInsertStatistics($batchData, $output);
                        $createdCount += count($batchData);
                        $batchData = [];
                    }
                }
            }

            // 处理剩余的批量数据
            if (!empty($batchData) && !$dryRun) {
                $this->batchInsertStatistics($batchData, $output);
                $createdCount += count($batchData);
            }

            $output->writeln('');
            $output->writeln('<info>处理完成！</info>');
            $output->writeln(sprintf('总计：%d 条记录，创建：%d 条，跳过：%d 条', 
                count($missingTasks), $createdCount, $skippedCount));

        } catch (\Exception $e) {
            $output->writeln('<error>创建失败：' . $e->getMessage() . '</error>');
            Log::error('CreateMissingStatistics 创建失败: ' . $e->getMessage() . ', file: ' . $e->getFile() . ', line: ' . $e->getLine());
            return 1;
        }

        return 0;
    }

    /**
     * 批量插入统计数据
     */
    private function batchInsertStatistics($batchData, Output $output)
    {
        if (empty($batchData)) {
            return;
        }

        try {
            $result = Db::name('task_statistics')->insertAll($batchData);
            
            if ($result !== false) {
                $output->writeln(sprintf(
                    '<info>成功创建 %d 条统计记录</info>',
                    count($batchData)
                ));
            } else {
                $output->writeln('<error>批量创建统计记录失败</error>');
            }
        } catch (\Exception $e) {
            $output->writeln('<error>批量插入失败：' . $e->getMessage() . '</error>');
            Log::error('CreateMissingStatistics 批量插入失败: ' . $e->getMessage());
            
            // 如果批量插入失败，尝试单条插入
            foreach ($batchData as $data) {
                try {
                    Db::name('task_statistics')->insert($data);
                    $output->writeln(sprintf(
                        '<info>单条创建 root_task_id=%d 成功</info>',
                        $data['root_task_id']
                    ));
                } catch (\Exception $singleException) {
                    $output->writeln(sprintf(
                        '<error>单条创建 root_task_id=%d 失败：%s</error>',
                        $data['root_task_id'],
                        $singleException->getMessage()
                    ));
                    Log::error('CreateMissingStatistics 单条插入失败 root_task_id=' . $data['root_task_id'] . ': ' . $singleException->getMessage());
                }
            }
        }
    }
}