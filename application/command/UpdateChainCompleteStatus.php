<?php

namespace app\command;

use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;
use think\Db;
use think\Log;

/**
 * 更新上链完成状态
 * 检查sw_task_statistics表中is_chain_complete != 1的记录
 * 根据实际上链任务数量更新chained_task_count和is_chain_complete字段
 */
class UpdateChainCompleteStatus extends Command
{
    protected function configure()
    {
        $this->setName('task:update-chain-complete')
            ->addOption('project', 'p', Option::VALUE_OPTIONAL, '指定项目ID', null)
            ->addOption('date', 'd', Option::VALUE_OPTIONAL, '指定统计日期(YYYY-MM-DD)', null)
            ->addOption('dry-run', null, Option::VALUE_NONE, '试运行模式，只显示不更新')
            ->addOption('batch-size', 'b', Option::VALUE_OPTIONAL, '批量处理大小', 50)
            ->setDescription('更新上链完成状态，检查未完整上链的统计记录');
    }

    protected function execute(Input $input, Output $output)
    {
        $projectId = $input->getOption('project');
        $date = $input->getOption('date');
        $dryRun = $input->hasOption('dry-run');
        $batchSize = (int)$input->getOption('batch-size');

        $output->writeln('<info>开始更新上链完成状态...</info>');
        
        if ($dryRun) {
            $output->writeln('<comment>试运行模式：只显示统计结果，不更新数据</comment>');
        }

        try {
            // 查找is_chain_complete != 1的统计记录
            $query = Db::name('task_statistics')
                ->alias('ts')
                ->where('ts.is_chain_complete', 0);

            if ($projectId) {
                $query->where('ts.project_id', $projectId);
            }

            if ($date) {
                $query->where('ts.stat_date', $date);
            }

            $incompleteStatistics = $query->field('ts.*')
                ->order('ts.root_task_id', 'asc')
                ->limit($batchSize)
                ->select();

            if (empty($incompleteStatistics)) {
                $output->writeln('<comment>没有找到需要更新上链状态的记录</comment>');
                return;
            }

            $output->writeln(sprintf('找到 %d 个需要更新上链状态的记录', count($incompleteStatistics)));

            $updatedCount = 0;
            $skippedCount = 0;
            $batchData = [];

            // 批量获取所有root_task_id
            $rootTaskIds = array_column($incompleteStatistics, 'root_task_id');
            
            // 批量查询任务总数
            $taskCounts = Db::name('task')
                ->whereIn('root_task_id', $rootTaskIds)
                ->field('root_task_id, COUNT(*) as task_count')
                ->group('root_task_id')
                ->select();
            
            // 批量查询已上链任务数
            $chainedCounts = Db::name('task')
                ->whereIn('root_task_id', $rootTaskIds)
                ->where('is_chain', 1)
                ->field('root_task_id, COUNT(*) as chained_count')
                ->group('root_task_id')
                ->select();
            
            // 构建映射数组
            $taskCountMap = array_column($taskCounts, 'task_count', 'root_task_id');
            $chainedCountMap = array_column($chainedCounts, 'chained_count', 'root_task_id');

            foreach ($incompleteStatistics as $stat) {
                $rootTaskId = $stat['root_task_id'];
                $projectId = $stat['project_id'];

                // 从批量查询结果中获取统计信息
                $taskCount = $taskCountMap[$rootTaskId] ?? 0;
                $chainedTaskCount = $chainedCountMap[$rootTaskId] ?? 0;
                $isChainComplete = ($taskCount > 0 && $chainedTaskCount == $taskCount) ? 1 : 0;

                // 检查是否有变化
                if ($stat['chained_task_count'] == $chainedTaskCount && 
                    $stat['is_chain_complete'] == $isChainComplete) {
                    
                    $output->writeln(sprintf(
                        '<comment>跳过 root_task_id=%d：上链状态已是最新值（上链数:%d, 完整:%d）</comment>',
                        $rootTaskId,
                        $chainedTaskCount,
                        $isChainComplete
                    ));
                    $skippedCount++;
                    continue;
                }

                if ($dryRun) {
                    $output->writeln(sprintf(
                        '<info>试运行：root_task_id=%d 将更新 [上链数:%d->%d, 完整:%d->%d]</info>',
                        $rootTaskId,
                        $stat['chained_task_count'],
                        $chainedTaskCount,
                        $stat['is_chain_complete'],
                        $isChainComplete
                    ));
                } else {
                    $batchData[] = [
                        'root_task_id' => $rootTaskId,
                        'chained_task_count' => $chainedTaskCount,
                        'is_chain_complete' => $isChainComplete,
                        'updatetime' => time()
                    ];
                    
                    // 批量更新
                    if (count($batchData) >= $batchSize) {
                        $this->batchUpdateStatistics($batchData, $output);
                        $updatedCount += count($batchData);
                        $batchData = [];
                    }
                }
            }

            // 处理剩余的批量数据
            if (!empty($batchData) && !$dryRun) {
                $this->batchUpdateStatistics($batchData, $output);
                $updatedCount += count($batchData);
            }

            $output->writeln('');
            $output->writeln('<info>更新完成！</info>');
            $output->writeln('');
            $output->writeln(sprintf('总计：%d 条记录，更新：%d 条，跳过：%d 条', 
            count($incompleteStatistics), $updatedCount, $skippedCount));
        
        Log::info(sprintf('UpdateChainCompleteStatus: 共更新 %d 条记录，跳过 %d 条记录', $updatedCount, $skippedCount));

        // 显示更新后的统计信息
        if (!$dryRun && $updatedCount > 0) {
            $finalStats = $this->getFinalStatistics();
            $output->writeln('');
            $output->writeln('<info>更新后的统计信息：</info>');
            $output->writeln(sprintf('总统计记录数：%d', $finalStats['total_count']));
            $output->writeln(sprintf('完整上链记录数：%d', $finalStats['complete_count']));
            $output->writeln(sprintf('不完整上链记录数：%d', $finalStats['incomplete_count']));
        }

    } catch (\Exception $e) {
        $output->writeln('<error>更新失败：' . $e->getMessage() . '</error>');
        return 1;
    }

    return 0;
}

    /**
     * 计算任务上链统计信息
     */
    private function calculateChainStatistics($rootTaskId, $projectId)
    {
        // 统计该主任务下的所有任务
        $taskCount = Db::name('task')
            ->where('root_task_id', $rootTaskId)
            ->count();

        // 统计已上链的任务数量
        $chainedTaskCount = Db::name('task')
            ->where('root_task_id', $rootTaskId)
            ->where('is_chain', 1)
            ->count();

        // 判断是否完整上链（所有任务都已上链）
        $isChainComplete = ($taskCount > 0 && $chainedTaskCount == $taskCount) ? 1 : 0;

        return [
            'task_count' => $taskCount,
            'chained_task_count' => $chainedTaskCount,
            'is_chain_complete' => $isChainComplete
        ];
    }

    /**
     * 批量更新统计数据
     */
    private function batchUpdateStatistics($batchData, Output $output)
    {
        if (empty($batchData)) {
            return;
        }

        try {
            // 使用事务进行批量更新
            Db::startTrans();
            
            $successCount = 0;
            foreach ($batchData as $data) {
                $result = Db::name('task_statistics')
                    ->where('root_task_id', $data['root_task_id'])
                    ->update([
                        'chained_task_count' => $data['chained_task_count'],
                        'is_chain_complete' => $data['is_chain_complete'],
                        'updatetime' => $data['updatetime']
                    ]);
                
                if ($result !== false) {
                    $successCount++;
                }
            }
            
            Db::commit();
            
            $output->writeln(sprintf('<info>批量更新 %d 条记录成功</info>', $successCount));
            Log::info(sprintf('UpdateChainCompleteStatus: 批量更新 %d 条记录成功', $successCount));
            
        } catch (\Exception $e) {
            Db::rollback();
            $output->writeln(sprintf('<error>批量更新失败：%s</error>', $e->getMessage()));
            Log::error(sprintf('UpdateChainCompleteStatus: 批量更新失败：%s', $e->getMessage()));
            
            // 如果批量更新失败，尝试单条更新
            foreach ($batchData as $data) {
                try {
                    Db::name('task_statistics')
                        ->where('root_task_id', $data['root_task_id'])
                        ->update([
                            'chained_task_count' => $data['chained_task_count'],
                            'is_chain_complete' => $data['is_chain_complete'],
                            'updatetime' => $data['updatetime']
                        ]);
                } catch (\Exception $updateException) {
                    $output->writeln(sprintf('<error>单条更新失败 root_task_id=%d：%s</error>', 
                        $data['root_task_id'], $updateException->getMessage()));
                    Log::error(sprintf('UpdateChainCompleteStatus: 单条更新失败 root_task_id=%d：%s', 
                        $data['root_task_id'], $updateException->getMessage()));
                }
            }
        }
    }

    /**
     * 显示更新后的统计信息
     */
    private function showUpdatedStatistics(Output $output, $projectId = null, $date = null)
    {
        $output->writeln('');
        $output->writeln('<info>=== 更新后上链状态统计 ===</info>');

        // 显示完整上链的统计
        $completeQuery = Db::name('task_statistics')
            ->alias('ts')
            ->where('ts.is_chain_complete', 1)
            ->field('COUNT(*) as complete_count, SUM(ts.chained_task_count) as total_chained');

        if ($projectId) {
            $completeQuery->where('ts.project_id', $projectId);
        }

        if ($date) {
            $completeQuery->where('ts.stat_date', $date);
        }

        $completeStats = $completeQuery->find();

        // 显示不完整上链的统计
        $incompleteQuery = Db::name('task_statistics')
            ->alias('ts')
            ->where('ts.is_chain_complete', '!=', 1)
            ->field('COUNT(*) as incomplete_count, SUM(ts.chained_task_count) as total_chained');

        if ($projectId) {
            $incompleteQuery->where('ts.project_id', $projectId);
        }

        if ($date) {
            $incompleteQuery->where('ts.stat_date', $date);
        }

        $incompleteStats = $incompleteQuery->find();

        $output->writeln(sprintf(
            '完整上链：%d 条记录，上链任务总数：%d',
            $completeStats['complete_count'] ?? 0,
            $completeStats['total_chained'] ?? 0
        ));
        
        $output->writeln(sprintf(
            '不完整上链：%d 条记录，上链任务总数：%d',
            $incompleteStats['incomplete_count'] ?? 0,
            $incompleteStats['total_chained'] ?? 0
        ));
    }

    /**
     * 获取最终统计信息
     */
    private function getFinalStatistics()
    {
        $totalCount = Db::name('task_statistics')->count();
        $completeCount = Db::name('task_statistics')->where('is_chain_complete', 1)->count();
        $incompleteCount = Db::name('task_statistics')->where('is_chain_complete', '!=', 1)->count();

        return [
            'total_count' => $totalCount,
            'complete_count' => $completeCount,
            'incomplete_count' => $incompleteCount
        ];
    }
}