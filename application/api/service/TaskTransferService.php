<?php

namespace app\api\service;

use app\common\model\Category as CategoryModel;
use app\common\model\Project as ProjectModel;
use app\common\model\SystemConfig;
use app\common\model\Task as TaskModel;
use app\common\model\TaskUser as TaskUserModel;
use app\common\model\TaskRecord as TaskRecordModel;
use app\service\dashboard_v2\TaskChainStatisticsService;
use TencentMapGeocoder;
use think\Db;
use think\Log;

/**
 * 任务流转服务类
 *
 * 负责处理任务链中任务的流转操作，包括：
 * - 验证任务状态和用户权限
 * - 更新任务采集数据
 * - 记录任务流转历史
 * - 更新任务统计信息
 */
class TaskTransferService
{
    /**
     * 任务流转主入口方法
     *
     * 处理任务链中非start任务的采集操作，主要流程：
     * 1. 验证任务和用户权限
     * 2. 更新任务状态和采集数据
     * 3. 记录操作历史
     * 4. 更新统计信息
     *
     * @param string $mobile 用户手机号
     * @param int $userId 用户ID
     * @param array $params 请求参数，包含：
     *        - id: 任务ID
     *        - latitude: 纬度
     *        - longitude: 经度
     *        - weight: 重量
     *        - image: 图片
     * @return bool 成功返回true，失败抛出异常
     * @throws \Exception 各种业务异常
     */
    public function taskTransfer($mobile, $userId, $params)
    {
        // 步骤1：验证任务存在性、状态和用户权限
        $task = $this->getValidTask($params['id'], $mobile);

        // 步骤2：在事务中执行所有更新操作
        Db::startTrans();
        try {
            // 更新当前任务的采集数据和状态
            $this->updateTaskData($task, $params, $mobile);

            // 更新前一个任务的派发时间
            $this->updatePreviousTask($task);

            // 创建任务记录（操作历史）
            $this->createTaskRecord($task, $userId);

            // 更新统计采集次数
            $this->updateTaskStatisticsCollected($task);

            // 提交事务
            Db::commit();
            return true;

        } catch (\Exception $e) {
            // 回滚事务，确保数据一致性
            Db::rollback();
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * 获取有效的任务并验证权限
     *
     * 验证规则：
     * 1. 任务必须存在
     * 2. 任务状态必须为1（待采集）
     * 3. 当前用户必须有操作此任务的权限
     *
     * @param int $taskId 任务ID
     * @param string $mobile 用户手机号
     * @return TaskModel 任务模型对象
     * @throws \Exception 验证失败时抛出异常
     */
    private function getValidTask($taskId, $mobile)
    {
        // 验证1：任务必须存在
        $task = TaskModel::get($taskId);
        if (!$task) {
            throw new \Exception('任务不存在');
        }

        // 验证2：任务状态必须为待采集状态
        // 防止重复采集或非法状态操作
        if ($task['status'] != 1) {
            throw new \Exception('当前任务还不能操作');
        }

        // 验证3：用户必须有操作此任务的权限
        // 通过TaskUser表验证用户与任务的关联关系
        $taskUser = TaskUserModel::where('task_id', $taskId)
            ->where('user_mobile', $mobile)
            ->find();

        if (!$taskUser) {
            throw new \Exception('您没有权限操作此任务');
        }

        return $task;
    }

    /**
     * 更新任务数据
     *
     * 更新任务的采集数据，包括：
     * - 地理位置信息
     * - 采集重量和图片
     * - 任务状态
     * - 采集时间和派发人信息
     *
     * @param TaskModel $task 任务对象
     * @param array $params 请求参数
     * @param string $mobile 用户手机号
     */
    private function updateTaskData($task, $params, $mobile)
    {
        $saveData = $this->prepareTaskUpdateData($task, $params, $mobile);
        $task->save($saveData);
    }

    /**
     * 准备任务更新数据
     *
     * 组装需要更新的任务数据，包括：
     * 1. 基础采集数据（经纬度、重量、状态）
     * 2. 用户和派发人信息
     * 3. 地理位置解析数据
     *
     * @param TaskModel $task 任务对象
     * @param array $params 请求参数
     * @param string $mobile 用户手机号
     * @return array 组装好的更新数据数组
     */
    private function prepareTaskUpdateData($task, $params, $mobile)
    {
        // 获取当前用户的任务关联信息
        $taskUser = TaskUserModel::where('task_id', $task['id'])
            ->where('user_mobile', $mobile)
            ->find();

        // 获取前一个任务的信息（派发人信息）
        $previousTask = TaskModel::where('id', $task['previous_task_id'])
            ->field('collector_name, collector_role_id, collection_time')
            ->find();

        // 基础更新数据
        $saveData = [
            'longitude' => $params['longitude'] ?? 0,  // 经度
            'latitude' => $params['latitude'] ?? 0,    // 纬度
            'weight' => $params['weight'] ?? 0,        // 重量
            'status' => 2,                             // 更新状态为2（已采集）
            'collector_name' => $taskUser['user_name'],     // 当前采集人姓名
            'collector_mobile' => $taskUser['user_mobile'], // 当前采集人手机号
            'dispatcher_name' => $previousTask['collector_name'] ?? '',     // 派发人姓名
            'dispatcher_role_id' => $previousTask['collector_role_id'] ?? '', // 派发人角色ID
            'dispatch_time' => $previousTask['collection_time'] ?? null,    // 派发时间（使用前一个任务的采集时间）
            'collection_time' => time(),               // 当前采集时间
        ];

        // 合并地理位置解析数据
        $locationData = $this->getLocationData($params);
        return array_merge($saveData, $locationData);
    }

    /**
     * 获取地理位置数据
     *
     * 使用腾讯地图API解析经纬度为具体地址信息
     *
     * @param array $params 请求参数
     * @return array 地理位置数据
     */
    private function getLocationData($params)
    {
        $lat = $params['latitude'] ?? 0;
        $lng = $params['longitude'] ?? 0;

        $data = [
            'image' => $params['image'] ?? '', // 采集图片
        ];

        // 使用腾讯地图API进行逆地理编码
        $qqMapKey = SystemConfig::getGroupAttribute('qq', 'map_key');
        $geocoder = new TencentMapGeocoder($qqMapKey);
        $result = $geocoder->geocode($lat, $lng, []);

        // 解析地址信息
        $data['collection_address'] = $result['address'] ?? '';    // 详细地址
        $data['province'] = $result['province'] ?? '';            // 省份
        $data['city'] = $result['city'] ?? '';                    // 城市
        $data['province_code'] = $this->getProvinceCode($data['province']); // 省份代码
        $data['city_code'] = $result['city_code'] ?? null;        // 城市代码

        return $data;
    }

    /**
     * 根据省份名称获取省份代码
     *
     * @param string $provinceName 省份名称
     * @return string|null 省份代码，找不到返回null
     */
    private function getProvinceCode($provinceName)
    {
        return Db::name('data_area')->where([
            'level' => 'province',  // 省级
            'pid' => 0,             // 父级为0
            'name' => $provinceName, // 省份名称
        ])->value('id');
    }

    /**
     * 更新前一个任务
     *
     * 更新前一个任务的派发时间，表示任务已经成功流转到下一环节
     *
     * @param TaskModel $task 当前任务对象
     */
    private function updatePreviousTask($task)
    {
        // 只有非start任务才有前一个任务
        if ($task['previous_task_id']) {
            TaskModel::where('id', $task['previous_task_id'])
                ->update(['dispatch_time' => time()]); // 更新派发时间为当前时间
        }
    }

    /**
     * 创建任务记录
     *
     * 记录任务流转的操作历史，用于追踪和分析
     *
     * @param TaskModel $task 任务对象
     * @param int $userId 用户ID
     */
    private function createTaskRecord($task, $userId)
    {
        // 获取项目信息
        $project = ProjectModel::get($task['project_id']);
        if (!$project) {
            return; // 项目不存在时不记录
        }

        // 获取分类信息映射
        $categoryMap = CategoryModel::getMapByIds([
            $project['category_id'],
            $project['sub_category_id']
        ]);

        // 构建任务记录数据
        $taskRecordData = [
            'user_id' => $userId,
            'project_id' => $project['id'],
            'task_id' => $task['id'],
            'project_type' => $categoryMap[$project['category_id']] ?? '',      // 项目类型
            'project_subtype' => $categoryMap[$project['sub_category_id']] ?? '', // 项目子类型
            'project_name' => $project['name'],      // 项目名称
            'product_name' => $project['product_name'], // 产品名称
            'createtime' => time(),                  // 创建时间
            'updatetime' => time(),                  // 更新时间
        ];

        TaskRecordModel::insert($taskRecordData);
    }

    /**
     * 如果是最后一个任务，更新统计信息
     *
     * 检查当前任务是否是任务链的最后一个任务，
     * 如果是则更新任务链统计信息，标记任务链完成
     *
     * @param TaskModel $task 任务对象
     */
    private function updateStatisticsIfLastTask($task)
    {
        // 检查是否存在后续任务
        $hasNextTask = TaskModel::where('previous_task_id', $task['id'])->value('id');

        // 如果没有后续任务，说明当前任务是任务链的终点
        if (!$hasNextTask) {
            $this->updateChainStatistics($task['root_task_id']);
        }
    }

    private function updateTaskStatisticsCollected($task)
    {
        // 查询task的主任务id
        $rootTaskId = TaskModel::where('id', $task['id'])->value('root_task_id');
        //sw_task_statistics的root_task_id = $rootTaskId，collected_task_count字段数量加1
        Db::name('task_statistics')->where('root_task_id', $rootTaskId)->update([
            'collected_task_count' => Db::raw('collected_task_count + 1')
        ]);
    }

    /**
     * 更新任务链统计信息（公共方法）
     *
     * 供其他服务调用，用于更新任务链的统计信息
     *
     * @param int $rootTaskId 根任务ID
     * @return bool
     */
    public function updateChainStatistics($rootTaskId)
    {
        try {
            $statisticsService = new TaskChainStatisticsService();
            return $statisticsService->updateChainStatistics($rootTaskId);
        } catch (\Exception $e) {
            Log::error('任务链统计更新失败: ' . $e->getMessage() . ' root_task_id: ' . $rootTaskId);
            return false;
        }
    }
}