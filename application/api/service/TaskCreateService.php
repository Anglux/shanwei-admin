<?php

namespace app\api\service;

use app\common\model\Category as CategoryModel;
use app\common\model\Project as ProjectModel;
use app\common\model\ProjectCollector as ProjectCollectorModel;
use app\common\model\SystemConfig;
use app\common\model\Task as TaskModel;
use app\common\model\TaskRecord as TaskRecordModel;
use app\common\model\TaskUser as TaskUserModel;
use app\service\dashboard_v2\TaskChainStatisticsService;
use TencentMapGeocoder;
use think\Db;
use think\Log;

/**
 * 任务创建服务类
 *
 * 负责处理项目任务链的创建，包括：
 * - 验证项目和回收员数据
 * - 创建任务链（发起方→处理方→终结方）
 * - 记录任务统计信息
 * - 处理地理位置数据
 */
class TaskCreateService
{
    /**
     * 流程类型映射配置
     * 定义不同角色组对应的任务类型
     */
    const ROLE_GROUP_MAP = [
        'start' => 1,   // 发起方 - 任务链的起点
        'process' => 2, // 处理方 - 任务链的中间处理环节
        'end' => 3,     // 终结方 - 任务链的终点
    ];

    /**
     * 创建任务链主入口方法
     *
     * @param string $mobile 用户手机号（用于权限验证）
     * @param int $userId 用户ID
     * @param array $params 请求参数，包含：
     *        - id: 项目ID
     *        - latitude: 纬度
     *        - longitude: 经度
     *        - weight: 重量
     *        - image: 图片
     * @return bool 创建成功返回true，失败抛出异常
     * @throws \Exception 各种业务异常
     */
    public function createTask($mobile, $userId, $params)
    {
        // 步骤1：获取项目基本信息并验证存在性
        $projectId = $params['id'];
        $project = $this->getProject($projectId);

        // 步骤2：获取有效的回收员列表（过滤掉非当前用户的start角色）
        $collectorList = $this->getValidCollectors($projectId, $mobile);

        // 步骤3：验证回收员数据的合法性
        $this->validateCollectors($collectorList, $mobile);

        // 步骤4：按角色组对回收员进行分组，便于后续按流程处理
        $groupedCollectors = $this->groupCollectorsByRole($collectorList);

        // 步骤5：保存完整的任务链数据
        return $this->saveTaskChain($groupedCollectors, $userId, $project, $params);
    }

    /**
     * 获取项目信息并验证存在性
     *
     * @param int $projectId 项目ID
     * @return ProjectModel 项目模型对象
     * @throws \Exception 项目不存在时抛出异常
     */
    private function getProject($projectId)
    {
        $project = ProjectModel::where('id', $projectId)->find();
        if (!$project) {
            throw new \Exception('项目不存在');
        }
        return $project;
    }

    /**
     * 获取有效的回收员列表
     *
     * 查询逻辑说明：
     * - 查询指定项目的所有回收员
     * - 对于role_group='start'的记录，只保留mobile=当前用户的数据
     * - 其他role_group的记录全部保留
     * - 按role_group和sort排序，确保流程顺序正确
     *
     * @param int $projectId 项目ID
     * @param string $mobile 当前用户手机号
     * @return array 回收员列表数组
     */
    private function getValidCollectors($projectId, $mobile)
    {
        $collectors = ProjectCollectorModel::where('project_id', $projectId)
            ->where(function ($query) use ($mobile) {
                // 条件1：role_group不是start的所有记录
                $query->where('role_group', '<>', 'start')
                    // 条件2：或者role_group是start且mobile是当前用户
                    ->whereOr(function ($subQuery) use ($mobile) {
                        $subQuery->where('role_group', 'start')
                            ->where('mobile', $mobile);
                    });
            })
            ->order('role_group', 'asc')  // 按角色组排序：start→process→end
            ->order('sort', 'asc')        // 同组内按sort字段排序
            ->select();

        return collection($collectors)->toArray();
    }

    /**
     * 验证回收员数据的合法性
     *
     * 验证规则：
     * 1. 回收员列表不能为空
     * 2. 第一个回收员（发起方）必须是当前用户
     * 3. 第一个回收员必须是start角色
     *
     * @param array $collectorList 回收员列表
     * @param string $mobile 当前用户手机号
     * @throws \Exception 验证失败时抛出异常
     */
    private function validateCollectors($collectorList, $mobile)
    {
        // 验证1：回收员列表不能为空
        if (empty($collectorList)) {
            throw new \Exception('项目不存在回收员');
        }

        // 验证2：第一个回收员（发起方）必须是当前用户
        // 防止用户操作不属于自己的项目
        if ($collectorList[0]['mobile'] != $mobile) {
            throw new \Exception('该项目已存在其他回收员');
        }

        // 验证3：第一个回收员必须是start角色
        // 确保任务链有合法的起点
        if ($collectorList[0]['role_group'] != 'start') {
            throw new \Exception('项目不存在发起方');
        }
    }

    /**
     * 按角色组对回收员进行分组
     *
     * 将平铺的回收员列表按role_group分组，生成如下结构：
     * [
     *     'start' => [回收员1, 回收员2...],
     *     'process' => [回收员3, 回收员4...],
     *     'end' => [回收员5, 回收员6...]
     * ]
     *
     * @param array $collectorList 平铺的回收员列表
     * @return array 按角色组分组的二维数组
     */
    private function groupCollectorsByRole($collectorList)
    {
        return array_reduce($collectorList, function ($carry, $item) {
            $carry[$item['role_group']][] = $item;
            return $carry;
        }, []);
    }

    /**
     * 保存完整的任务链数据（事务保护）
     *
     * 主要步骤：
     * 1. 开启数据库事务
     * 2. 准备任务数据并创建所有任务
     * 3. 创建任务记录
     * 4. 记录统计信息
     * 5. 提交事务
     *
     * @param array $groupedCollectors 分组后的回收员数据
     * @param int $userId 用户ID
     * @param ProjectModel $project 项目对象
     * @param array $params 请求参数
     * @return bool 成功返回true
     * @throws \Exception 失败时回滚事务并抛出异常
     */
    private function saveTaskChain($groupedCollectors, $userId, $project, $params)
    {
        // 开启事务，确保数据一致性
        Db::startTrans();
        try {
            // 步骤1：准备任务数据并创建所有任务记录
            $taskData = $this->prepareTaskData($groupedCollectors, $userId, $project, $params);

            // 步骤2：创建任务记录（用于历史追踪）
            $this->createTaskRecords($taskData, $userId, $project);

            // 步骤3：记录任务链统计信息（用于数据分析）
            $this->recordStatistics($taskData, $project);

            // 步骤4：如果是单任务链（只有发起方，没有处理方和终结方），需要更新统计信息标记任务完成
            // 这种情况通常发生在任务链只有start组，没有process和end组
            if (count($groupedCollectors) === 1) {
                $transferService = new TaskTransferService();
                $transferService->updateChainStatistics($taskData['root_task_id']);
            }

            // 提交事务，所有操作成功才持久化到数据库
            Db::commit();
            return true;

        } catch (\Exception $e) {
            // 回滚事务，确保数据一致性
            Db::rollback();
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * 准备任务数据并创建任务链
     *
     * 遍历所有角色组，为每个组创建对应的任务：
     * - start组：创建发起任务，包含完整的地理位置信息
     * - process组：创建处理任务
     * - end组：创建终结任务
     *
     * @param array $groupedCollectors 分组后的回收员数据
     * @param int $userId 用户ID
     * @param ProjectModel $project 项目对象
     * @param array $params 请求参数
     * @return array 包含任务链完整信息的数组
     */
    private function prepareTaskData($groupedCollectors, $userId, $project, $params)
    {
        $previousTaskId = null;    // 前一个任务的ID，用于构建链式关系
        $rootTaskId = 0;           // 根任务ID（即start任务的ID）
        $taskIds = [];              // 所有创建的任务ID集合
        $roleIds = [];              // 所有涉及的角色ID集合
        $locationData = [];         // 地理位置数据（只在start任务中获取）

        // 按角色组顺序遍历：start → process → end
        foreach ($groupedCollectors as $group => $collectors) {
            // 跳过空的分组（除了start组必须存在）
            if (empty($collectors)) {
                if ($group == 'start') {
                    throw new \Exception('项目不存在发起方');
                }
                continue;
            }

            // 为当前角色组创建单个任务
            $taskInfo = $this->createSingleTask(
                $group,             // 角色组类型
                $collectors,        // 该组的回收员列表
                $userId,            // 用户ID
                $project,           // 项目对象
                $previousTaskId,    // 前一个任务ID（用于链式关联）
                $rootTaskId,        // 根任务ID
                $params,            // 请求参数
                $locationData       // 地理位置数据（引用传递，在start任务中填充）
            );

            // 更新链式关系变量
            $previousTaskId = $taskInfo['task_id'];
            $taskIds[] = $taskInfo['task_id'];
            $roleIds[] = $taskInfo['role_id'];

            // 如果是start任务，记录为根任务
            if ($group == 'start') {
                $rootTaskId = $taskInfo['task_id']; // 根任务ID，在此赋值
                $locationData = $taskInfo['location_data'];
            }
        }

        // 返回任务链的完整信息，用于后续的记录和统计
        return [
            'project_id' => $project['id'],
            'project_name' => $project['name'],
            'task_ids' => $taskIds,
            'role_ids' => $roleIds,
            'root_task_id' => $rootTaskId,
            'chain_task_count' => count($groupedCollectors),
            'location_data' => $locationData,
            'category_id' => $project['category_id'],
            'sub_category_id' => $project['sub_category_id'],
            'weight' => $params['weight'] ?? 0,
        ];
    }

    /**
     * 创建单个任务
     *
     * @param string $group 角色组类型（start/process/end）
     * @param array $collectors 该组的回收员列表
     * @param int $userId 用户ID
     * @param ProjectModel $project 项目对象
     * @param int|null $previousTaskId 前一个任务ID
     * @param int $rootTaskId 根任务ID
     * @param array $params 请求参数
     * @param array $locationData 地理位置数据（引用）
     * @return array 包含任务ID、角色ID和位置数据的数组
     * @throws \Exception 角色组映射不存在时抛出异常
     */
    private function createSingleTask($group, $collectors, $userId, $project,
                                      $previousTaskId, $rootTaskId, $params, &$locationData)
    {
        // 获取当前组的第一个回收员（通常每个组只有一个回收员）
        $collector = $collectors[0];

        // 根据角色组获取任务类型
        $type = self::ROLE_GROUP_MAP[$group] ?? 0;
        if ($type == 0) {
            throw new \Exception('项目不存在处理方');
        }

        // 构建任务基础数据
        $taskData = [
            'project_id' => $project['id'],
            'user_id' => $userId,
            'collector_name' => '',                    // 后续根据情况填充
            'collector_role_id' => $collector['role_id'],
            'collector_mobile' => '',                  // 后续根据情况填充
            'dispatcher_name' => '',                   // 派发人姓名
            'dispatcher_role_id' => '',                // 派发人角色ID
            'status' => $group == 'start' ? 2 : 1,     // start任务状态为2（已采集），其他为1（待采集）
            'type' => $type,                           // 任务类型（1=源头, 2=中转者, 3=回收商）
            'previous_task_id' => $previousTaskId,     // 前一个任务ID，构建任务链
            'dispatch_time' => $group == 'start' ? time() : null, // start任务立即派发

            'category_id' => $project['category_id'],
            'sub_category_id' => $project['sub_category_id'],

            'root_task_id' => $rootTaskId,             // 根任务ID
            'pid' => $rootTaskId, // 首次创建的时候是0，循环第二次时候是上一次任务的ID
        ];

        // 如果是start任务，需要处理地理位置信息和采集数据
        if ($group == 'start') {
            $locationData = $this->getLocationData($params);
            $taskData = array_merge($taskData, $locationData);
            // 设置start任务的回收员信息
            $taskData['collector_name'] = $collector['name'];
            $taskData['collector_mobile'] = $collector['mobile'];
        }

        // 创建任务记录
        $task = TaskModel::create($taskData);

        if ($rootTaskId == 0) {
            // 如果是根任务，则将根任务ID设置为自身ID
            $task->root_task_id = $task->id;
            $task->save();
        }

        // 创建任务与用户的关联关系
        $this->createTaskUsers($task->id, $collectors, $type, $group);

        return [
            'task_id' => $task->id,
            'role_id' => $collector['role_id'],
            'location_data' => $locationData,
        ];
    }

    /**
     * 获取地理位置数据
     *
     * 使用腾讯地图API将经纬度坐标解析为具体地址信息
     *
     * @param array $params 请求参数，包含latitude、longitude等
     * @return array 包含完整地理位置信息的数组
     */
    private function getLocationData($params)
    {
        $lat = $params['latitude'] ?? 0;
        $lng = $params['longitude'] ?? 0;

        // 基础采集数据
        $data = [
            'longitude' => $lng,
            'latitude' => $lat,
            'weight' => $params['weight'] ?? 0,
            'image' => $params['image'] ?? '',
            'collection_time' => time(), // 记录采集时间
        ];

        // 使用腾讯地图API进行逆地理编码（坐标→地址）
        $qqMapKey = SystemConfig::getGroupAttribute('qq', 'map_key');
        $geocoder = new TencentMapGeocoder($qqMapKey);
        $result = $geocoder->geocode($lat, $lng, []);

        // 解析地图API返回的地址信息
        $data['collection_address'] = $result['address'] ?? '';    // 详细地址
        $data['province'] = $result['province'] ?? '';            // 省份
        $data['city'] = $result['city'] ?? '';                    // 城市
        $data['region'] = $result['district'] ?? '';                    // 区、省
        $data['province_code'] = $this->getProvinceCode($result['adcode']); // 省份代码
        $data['city_code'] = $this->getCityCode($result['adcode']);        // 城市代码
        $data['region_code'] = $result['adcode'] ?? null;        // 区、省代码

        return $data;
    }

    /**
     * 根据省份名称获取省份代码
     *
     * @param string $adcode 行政区划代码
     * @return string|null 省份代码，找不到返回null
     */
    private function getProvinceCode($adcode)
    {
        // $adcode获取前两位，后面补4个0
        $provinceCode = substr($adcode, 0, 2) . '0000';
        return $provinceCode;
//        return Db::name('data_area')->where([
//            'level' => 'province',  // 省级
//            'pid' => 0,             // 父级为0
//            'name' => $provinceName, // 省份名称
//        ])->value('id');
    }

    private function getCityCode($adcode)
    {
        $cityCode = substr($adcode, 0, 4) . '00';
        return $cityCode;
    }

    /**
     * 创建任务用户关联关系
     *
     * 为每个任务创建对应的用户关联记录，记录哪些用户参与了这个任务
     *
     * @param int $taskId 任务ID
     * @param array $collectors 回收员列表
     * @param int $type 任务类型
     * @param string $group 角色组
     */
    private function createTaskUsers($taskId, $collectors, $type, $group)
    {
        foreach ($collectors as $collector) {
            TaskUserModel::create([
                'task_id' => $taskId,
                'user_id' => 0,                         // 用户ID（暂设为0）
                'user_name' => $collector['name'],      // 用户姓名
                'user_mobile' => $collector['mobile'],  // 用户手机号
                'role_id' => $collector['role_id'],     // 角色ID
                'role_name' => '',                      // 角色名称（暂空）
                'type' => $type,                        // 任务类型
                'status' => $group == 'start' ? 1 : 0,  // 状态：start任务为1（已完成），其他为0（未开始）
            ]);
        }
    }

    /**
     * 创建任务记录（用于历史追踪）
     *
     * 只在创建start任务时记录，作为整个任务链的代表记录
     *
     * @param array $taskData 任务数据
     * @param int $userId 用户ID
     * @param ProjectModel $project 项目对象
     */
    private function createTaskRecords($taskData, $userId, $project)
    {
        if (empty($taskData['task_ids'])) {
            return;
        }

        // 获取分类信息映射
        $categoryMap = CategoryModel::getMapByIds([
            $project['category_id'],
            $project['sub_category_id']
        ]);

        // 构建任务记录数据（使用第一个任务ID作为代表）
        $taskRecordData = [
            'user_id' => $userId,
            'project_id' => $project['id'],
            'task_id' => $taskData['task_ids'][0], // 使用主任务ID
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
     * 记录任务链统计信息
     *
     * 用于数据分析和报表统计，记录整个任务链的汇总信息
     *
     * @param array $taskData 任务数据
     * @param ProjectModel $project 项目对象
     */
    private function recordStatistics($taskData, $project)
    {
        $statisticsService = new TaskChainStatisticsService();
        $statisticsService->createChainStatistics([
            'project_id' => $project['id'],
            'project_name' => $project['name'],
            'province_code' => $taskData['location_data']['province_code'] ?? null,
            'province' => $taskData['location_data']['province'] ?? null,
            'city_code' => $taskData['location_data']['city_code'] ?? null,
            'city' => $taskData['location_data']['city'] ?? null,
            'region_code' => $taskData['location_data']['region_code'] ?? null,
            'region' => $taskData['location_data']['region'] ?? null,
            'collector_role_ids' => $taskData['role_ids'],     // 所有角色ID
            'task_ids' => $taskData['task_ids'],              // 所有任务ID
            'root_task_id' => $taskData['root_task_id'],      // 根任务ID
            'chain_task_count' => $taskData['chain_task_count'], // 任务链长度
            'category_id' => $project['category_id'],         // 分类ID
            'sub_category_id' => $project['sub_category_id'], // 子分类ID
            'last_task_weight' => $taskData['weight'],
            'collected_task_count' => 1, // 已采集任务数，当创建任务时，任务链长度为1时。后续采集该值加1
        ]);
    }

    /**
     * 更新单任务链的统计信息
     *
     * 当任务链只有一个角色组（只有发起方）时，任务在创建的同时就完成了，
     * 需要调用统计服务更新任务状态为已完成
     *
     * @param int $rootTaskId 根任务ID
     */
    private function updateStatisticsForSingleTaskChain($rootTaskId)
    {
        try {
            $statisticsService = new TaskChainStatisticsService();
            $statisticsService->updateChainStatistics($rootTaskId);
        } catch (\Exception $e) {
            // 统计更新失败不应该影响主流程，记录日志但继续执行
            Log::error('单任务链统计更新失败: ' . $e->getMessage() . ' root_task_id: ' . $rootTaskId);
        }
    }
}