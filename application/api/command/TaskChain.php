<?php

namespace app\api\command;

use app\api\service\ToolchainService;
use app\common\model\ToolchainVid as ToolchainVidModel;
use app\common\model\Task as TaskModel;
use think\Cache;
use think\console\Command;
use think\console\Input;
use think\console\Output;
use think\Db;
use think\Log;

/**
 * 定时处理任务上链操作
 */
class TaskChain extends Command
{
    protected function configure()
    {
        // 任务定时上链操作，10分钟执行一次
        $this->setName('taskChain')->setDescription('任务上链');
    }

    protected function execute(Input $input, Output $output)
    {
        $output->writeln("TaskChain Start: " . date('Y-m-d H:i:s'));

        try {
            // 1. 获取待上链任务（最多100条）
            $taskList = TaskModel::where('is_chain', 0)
                ->field([
                    'id', 'project_id', 'user_id', 'dispatcher_name',
                    'dispatcher_role_id', 'collector_name', 'collector_role_id',
                    'collector_mobile', 'type', 'previous_task_id', 'root_task_id',
                    'collection_address', 'longitude', 'latitude', 'weight'
                ])
                ->limit(100)
                ->select();

            if (empty($taskList)) {
                $output->writeln('没有需要处理的任务');
                Log::info('TaskChain: 无待处理任务');
                return 0;
            }

            $taskCount = count($taskList);
            $output->writeln("发现 {$taskCount} 个待上链任务");

            // 2. 获取可用的 vid 列表
            $vidList = ToolchainVidModel::where('task_id', 0)
                ->limit($taskCount)
                ->column('vid');

            if (count($vidList) < $taskCount) {
                $output->writeln('VID 数量不足');
                Log::warning("TaskChain: VID 不足，需要 {$taskCount}，仅获得 " . count($vidList));
                Cache::set('addVidQueue', 1);
                return -1;
            }

            // 3. 构造上链数据
            $hashList = [];
            $updateMap = []; // vid => task_id
            foreach ($taskList as $index => $task) {
                $dataHash = hash('sha256', json_encode($task, JSON_UNESCAPED_UNICODE));
                $vid = $vidList[$index];
                $hashList[] = [
                    'dataHash' => $dataHash,
                    'vid' => $vid,
                ];
                $updateMap[$vid] = $task->id;
            }

            // 4. 调用上链服务
            $toolchainService = new ToolchainService();
            $chainResult = $toolchainService->batchTaskChain($hashList);

            if (isset($chainResult['errorMsg'])) {
                throw new \Exception("上链失败: " . $chainResult['errorMsg']);
            }

            // 5. 批量更新 vid 绑定 task_id（使用事务）
            Db::startTrans();
            try {
                $this->batchUpdateVidTaskId($updateMap);
                Db::commit();
                $output->writeln("TaskChain 成功更新 {$taskCount} 条 VID 绑定");
            } catch (\Exception $e) {
                Db::rollback();
                Log::error("TaskChain: 批量更新 VID 失败 - " . $e->getMessage());
                throw $e;
            }

        } catch (\Exception $e) {
            $output->writeln("TaskChain Error: " . $e->getMessage());
            Log::error("TaskChain 执行异常: " . $e->getMessage() .
                ', file:' . $e->getFile() .
                ', line:' . $e->getLine()
            );
            return -1;
        } finally {
            $output->writeln("TaskChain End: " . date('Y-m-d H:i:s'));
        }

        return 0;
    }

    /**
     * 安全批量更新 vid -> task_id 映射
     * 使用 CASE WHEN + 预处理方式防止 SQL 注入
     *
     * @param array $updateMap [vid => task_id, ...]
     * @return void
     * @throws \Exception
     */
    private function batchUpdateVidTaskId(array $updateMap): void
    {
        if (empty($updateMap)) {
            return;
        }

        // 使用参数绑定方式构造 CASE WHEN
        $cases = [];
        $params = [];
        $vids = array_keys($updateMap);

        foreach ($updateMap as $vid => $taskId) {
            $cases[] = "WHEN ? THEN ?";
            $params[] = $vid;
            $params[] = $taskId;
        }

        $casesStr = implode(' ', $cases);
        $inPlaceholders = implode(',', array_fill(0, count($vids), '?'));

//        $sql = "UPDATE sw_toolchain_vid SET task_id = CASE vid {$casesStr} END WHERE vid IN ({$inPlaceholders})";
        $sql = "UPDATE sw_toolchain_vid 
            SET task_id = CASE vid {$casesStr} END, 
                apply_time = ? 
            WHERE vid IN ({$inPlaceholders})";
        $params = array_merge($params, [time()], $vids); // 后面的 ? 对应 IN 条件

        $affected = Db::execute($sql, $params);

        if ($affected !== count($updateMap)) {
            throw new \Exception("VID 批量更新影响行数异常，期望: " . count($updateMap) . "，实际: {$affected}");
        }
    }
}