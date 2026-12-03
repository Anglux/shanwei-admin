<?php

namespace app\api\command;

use think\console\Command;
use think\console\Input;
use think\console\Output;
use think\Db;
use think\Log;

/**
 * 查询任务上链结果
 */
class ChainQuery extends Command
{
    protected function configure()
    {
        // 定时查询任务上链结果，得到区块链交易号并更新
        $this->setName('chainQuery')->setDescription('Chain Query');
    }

    protected function execute(Input $input, Output $output)
    {
        $output->writeln("ChainQuery Start:" . date('Y-m-d H:i:s'));

        // 查询任务上链请求超过10分钟未处理的任务（时间太近，可能没有上链成功，消耗API使用次数）
        $chainVidModel = new \app\common\model\ToolchainVid();
        $list = $chainVidModel->where('apply_time', '<', time() - 600)
            ->where(function ($query) {
                $query->where('chain_status', null)->whereOr('chain_status', '<>', 'SUCCESS');
            })
            ->where(function ($query) {
                $query->where('tx_id', '')->whereOr('tx_id', null);
            })
            ->field('id, vid, task_id')
            ->limit(100)
            ->select();

        $output->writeln("ChainQuery Count:" . count($list));

        $service = new \app\api\service\ToolchainService();
        $taskModel = new \app\common\model\Task();
        $taskStatisticsModel = new \app\common\model\TaskStatistics();
        $currentTime = time();
        $updateCount = 0;
        $logTxIds = [];

        Db::startTrans();
        try {
            foreach ($list as $item) {
                $vid = $item['vid'];
                $result = $service->hashQuery($vid);
                if ($result) {

                    $logTxIds[] = ['vid' => $vid, 'tx_id' => $result['tx_id']];

                    // 更新
                    $chainVidModel->where('vid', $vid)->update([
                        'tx_id' => $result['tx_id'],
                        'chain_status' => $result['chain_status'],
                        'chain_time' => $currentTime,
                    ]);

                    $task = $taskModel->where('id', $item['task_id'])->find();
                    if ($task) {
                        // 更新任务状态
                        $taskModel->where('id', $item['task_id'])->update([
                            'chain_time' => $currentTime,
                            'is_chain' => 1,
                            'status' => 2, // 2=已采集
                            'chain_query_log' => 'chain Query, tx_id:' . $result['tx_id'] . ',vid:' . $vid,
                        ]);

                        // 使用查询到的任务对象判断类型
                        if ($task->type == 3) {
                            $taskStatisticsModel->where('root_task_id', $task->root_task_id)->update([
                                'last_task_weight' => $task->weight,
                                'is_chain_complete' => 1,
                                'chained_task_count' => Db::raw('chain_task_count')
                            ]);
                        }
                    }

                    $updateCount++;
                }
            }
            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            Log::info("ChainQuery Error:" . $e->getMessage());
            $output->writeln("ChainQuery Error:" . $e->getMessage());
        }

        $output->writeln("ChainQuery 更新记录:" . json_encode($logTxIds));
        $output->writeln("ChainQuery 更新数量:" . $updateCount);
        $output->writeln("ChainQuery End:" . date('Y-m-d H:i:s'));
    }
}