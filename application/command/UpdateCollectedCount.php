<?php
declare(strict_types=1);

namespace app\command;

use think\console\Command;
use think\console\Input;
use think\console\input\Argument;
use think\console\input\Option;
use think\console\Output;
use think\Db;
use think\Log;

/**
 * 更新已采集任务数脚本
 * 
 * 功能：查询task_statistics表中chain_task_count != collected_task_count的记录，
 *       根据root_task_id查询task表中is_chain=1的任务数量，更新到collected_task_count字段
 * 
 * 使用示例：
 * php think task:update-collected-count
 * php think task:update-collected-count --project=123
 * php think task:update-collected-count --date=2024-01-01
 * php think task:update-collected-count --dry-run
 */
class UpdateCollectedCount extends Command
{
    protected function configure()
    {
        $this->setName('task:update-collected-count')
            ->setDescription('更新已采集任务数统计')
            ->addOption('project', 'p', Option::VALUE_OPTIONAL, '指定项目ID')
            ->addOption('date', 'd', Option::VALUE_OPTIONAL, '指定统计日期(YYYY-MM-DD格式)')
            ->addOption('dry-run', null, Option::VALUE_NONE, '试运行模式，只显示不执行')
            ->addOption('batch-size', 'b', Option::VALUE_OPTIONAL, '批量处理大小', '1000')
            ->setHelp("查询task_statistics表中chain_task_count != collected_task_count的记录，根据root_task_id查询task表中status=2（已采集）的任务数量，更新collected_task_count字段");
    }

    protected function execute(Input $input, Output $output)
    {
        $startTime = microtime(true);
        $output->writeln('开始更新已采集任务数统计...');

        $projectId = $input->getOption('project');
        $statDate = $input->getOption('date');
        $dryRun = $input->getOption('dry-run');
        $batchSize = (int)$input->getOption('batch-size');

        // 验证日期格式
        if ($statDate && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $statDate)) {
            $output->error('日期格式错误，请使用YYYY-MM-DD格式');
            return 1;
        }

        try {
            $updatedCount = $this->updateCollectedCount($projectId, $statDate, $dryRun, $batchSize, $output);
            
            $endTime = microtime(true);
            $duration = round($endTime - $startTime, 2);
            
            if ($dryRun) {
                $output->info("试运行完成，共{$updatedCount}条记录需要更新，耗时{$duration}秒");
            } else {
                $output->info("更新完成，共更新{$updatedCount}条记录，耗时{$duration}秒");
                Log::info(sprintf('UpdateCollectedCount: 共更新 %d 条记录', $updatedCount));
            }
            
            return 0;
            
        } catch (\Exception $e) {
            $output->error('更新失败: ' . $e->getMessage());
            Log::error('UpdateCollectedCount 执行失败: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            return 1;
        }
    }

    /**
     * 更新已采集任务数统计
     */
    private function updateCollectedCount($projectId, $statDate, $dryRun, $batchSize, $output)
    {
        $totalUpdated = 0;
        $offset = 0;

        do {
            // 查询chain_task_count != collected_task_count的统计记录
            $query = Db::name('task_statistics')
                ->where('chain_task_count', '<>', Db::raw('collected_task_count'));
            
            // 项目筛选
            if ($projectId) {
                $query->where('project_id', $projectId);
            }

            // 日期筛选
            if ($statDate) {
                $query->where('stat_date', $statDate);
            }

            $statistics = $query->limit($offset, $batchSize)->select();

            if (empty($statistics)) {
                break;
            }

            $rootTaskIds = array_column($statistics, 'root_task_id');

            // 查询task表中status=2（已采集）的任务数量，按root_task_id分组
            $chainTaskCounts = Db::name('task')
                ->where('root_task_id', 'in', $rootTaskIds)
                ->where('status', 2)
                ->field('root_task_id, COUNT(*) as chain_count')
                ->group('root_task_id')
                ->select();

            // 构建任务数量映射
            $chainCountMap = [];
            foreach ($chainTaskCounts as $item) {
                $chainCountMap[$item['root_task_id']] = $item['chain_count'];
            }

            // 构建更新数据
            $updateData = [];
            foreach ($statistics as $stat) {
                $rootTaskId = $stat['root_task_id'];
                $actualChainCount = $chainCountMap[$rootTaskId] ?? 0;
                $currentCollectedCount = $stat['collected_task_count'];

                // 只有当采集数与实际的链任务数不同时才更新
                if ($actualChainCount != $currentCollectedCount) {
                    $updateData[] = [
                        'root_task_id' => $rootTaskId,
                        'collected_task_count' => $actualChainCount,
                        'old_count' => $currentCollectedCount,
                        'new_count' => $actualChainCount
                    ];
                }
            }

            if (!empty($updateData)) {
                if ($dryRun) {
                    // 试运行模式：显示将要更新的数据
                    $output->writeln("\n[试运行] 将要更新以下记录的collected_task_count:");
                    foreach ($updateData as $data) {
                        $output->writeln(sprintf(
                            "  root_task_id=%d: %d → %d",
                            $data['root_task_id'],
                            $data['old_count'],
                            $data['new_count']
                        ));
                    }
                    $totalUpdated += count($updateData);
                } else {
                    // 实际更新模式
                    $updateCount = $this->batchUpdateCollectedCount($updateData, $output);
                    $totalUpdated += $updateCount;
                    
                    if ($updateCount > 0) {
                        $output->writeln("已更新 {$updateCount} 条记录的collected_task_count");
                    }
                }
            } else {
                $output->writeln("本批次无需更新");
            }

            $offset += $batchSize;
            
            // 输出进度
            if ($offset % 10000 == 0) {
                $output->writeln("已处理 {$offset} 条记录...");
            }

        } while (count($statistics) == $batchSize);

        return $totalUpdated;
    }

    /**
     * 批量更新已采集任务数（使用真正的批量SQL更新）
     */
    private function batchUpdateCollectedCount($updateData, $output)
    {
        if (empty($updateData)) {
            return 0;
        }
        
        try {
            // 构建批量更新SQL - 使用CASE WHEN语法一次性更新多条记录
            $tableName = Db::getConfig('prefix') . 'task_statistics';
            $updateTime = time();
            $updateCases = [];
            $rootTaskIds = [];
            
            foreach ($updateData as $data) {
                $rootTaskId = $data['root_task_id'];
                $newCount = $data['new_count'];
                $updateCases[] = "WHEN $rootTaskId THEN $newCount";
                $rootTaskIds[] = $rootTaskId;
            }
            
            $caseSql = implode(' ', $updateCases);
            $rootTaskIdsStr = implode(',', $rootTaskIds);
            
            // 执行批量更新SQL - 单条SQL语句更新所有记录
            $sql = "UPDATE {$tableName} 
                   SET collected_task_count = CASE root_task_id {$caseSql} END,
                       updatetime = {$updateTime}
                   WHERE root_task_id IN ({$rootTaskIdsStr})";
            
            $startTime = microtime(true);
            $result = Db::execute($sql);
            $execTime = round((microtime(true) - $startTime) * 1000, 2);
            
            $successCount = count($updateData);
            
            Log::info(sprintf('UpdateCollectedCount 批量更新成功: %d 条记录, SQL执行时间: %sms', $successCount, $execTime));
            $output->writeln(sprintf("批量更新完成: %d 条记录, SQL执行时间: %sms", $successCount, $execTime));
            return $successCount;
            
        } catch (\Throwable $e) {
            Log::error('UpdateCollectedCount 批量更新失败: ' . $e->getMessage());
            $output->writeln("批量更新失败: " . $e->getMessage());
            
            // 批量更新失败，尝试单条更新
            $output->writeln("尝试单条更新...");
            return $this->singleUpdateCollectedCount($updateData, $output);
        }
    }

    /**
     * 单条更新已采集任务数（批量更新失败时的降级方案）
     */
    private function singleUpdateCollectedCount($updateData, $output)
    {
        $successCount = 0;
        
        foreach ($updateData as $data) {
            try {
                $result = Db::name('task_statistics')
                        ->where('root_task_id', $data['root_task_id'])
                        ->update([
                            'collected_task_count' => $data['new_count'],
                            'updatetime' => time()
                        ]);
                
                if ($result !== false) {
                    $successCount++;
                }
                
            } catch (\Throwable $e) {
                Log::error('UpdateCollectedCount 单条更新失败 root_task_id=' . $data['root_task_id'] . ': ' . $e->getMessage());
                $output->writeln("更新 root_task_id={$data['root_task_id']} 失败: " . $e->getMessage());
            }
        }
        
        return $successCount;
    }
}