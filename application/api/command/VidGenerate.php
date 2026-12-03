<?php

namespace app\api\command;

use app\api\service\ToolchainService;
use think\Cache;
use think\console\Command;
use think\console\Input;
use think\console\Output;

/**
 * 生成VID
 */
class VidGenerate extends Command
{
    protected function configure()
    {
        $this->setName('vidGenerate')->setDescription('VID 生成');
    }

    protected function execute(Input $input, Output $output)
    {
        $output->writeln("VidGenerate Start:" . date('Y-m-d H:i:s'));
        $minAvailableVid = 100;
        $generateCount = 1000;

        // 判断是否需要生成：查询可用 VID 数量
        $chainVidModel = new \app\common\model\ToolchainVid();
        $count = $chainVidModel->where('task_id', 0)
            ->where(function ($query) {
                $query->where('tx_id', '')->whereOr('tx_id', null);
            })
            ->count();

        // 如果当前数量不足，或者有 addVidQueue 缓存标记，才触发生成
        if ($count < $minAvailableVid || Cache::has('addVidQueue')) {
            $output->writeln('生成 VID 中...');
            // 执行生成（无论哪种条件触发，都只生成一次）
            $toolchainService = new \app\api\service\ToolchainService();
            $result = $toolchainService->vidGenerate($generateCount);

            if ($result) {
                $output->writeln('生成 VID 成功');
                // 成功后清除缓存标记（仅当缓存存在时才清除）
                if (Cache::has('addVidQueue')) {
                    Cache::rm('addVidQueue'); // 更语义化的写法（等同于 rm）
                }
            }
        }

        $output->writeln("VidGenerate End:" . date('Y-m-d H:i:s'));
    }
}