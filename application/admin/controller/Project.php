<?php

namespace app\admin\controller;

use app\common\controller\Backend;
use think\Db;
use think\exception\DbException;
use think\exception\PDOException;
use think\exception\ValidateException;
use Exception;

/**
 * 项目管理
 *
 * @icon fa fa-circle-o
 */
class Project extends Backend
{

    /**
     * Project模型对象
     * @var \app\admin\model\Project
     */
    protected $model = null;

    public function _initialize()
    {
        parent::_initialize();
        $this->model = new \app\admin\model\Project;
        $this->view->assign("typeList", $this->model->getTypeList());
        $this->view->assign("statusList", $this->model->getStatusList());

        $categoryDefault = \app\common\model\Category::getDefaultOne();
        $this->view->assign("categoryDefault", $categoryDefault);

        $categoryModel = new \app\admin\model\Category();
        $categoryList = $categoryModel->getParentMap();
        $subCategoryList = $categoryModel->getSubMap();
        $this->view->assign("categoryList", $categoryList);
        $this->assignconfig("categoryList", $categoryList);
        $this->view->assign("subCategoryList", $subCategoryList);
        $this->assignconfig("subCategoryList", $subCategoryList);
    }

    public function index()
    {
        // 是否关联查询
        $this->relationSearch = true;
        //设置过滤方法
        $this->request->filter(['strip_tags', 'trim']);
        if (false === $this->request->isAjax()) {
            return $this->view->fetch();
        }
        //如果发送的来源是 Selectpage，则转发到 Selectpage
        if ($this->request->request('keyField')) {
            return $this->selectpage();
        }
        [$where, $sort, $order, $offset, $limit] = $this->buildparams();

        //获取当前管理员角色组，找出角色组ID是否有=1
        $groups = $this->auth->getGroups();
        $hasGroupId1 = in_array(1, array_column($groups, 'group_id'));
        if ($hasGroupId1) {
            // 超级管理员，显示所有
            $list = $this->model
                ->with(['category', 'subcategory'])
                ->where($where)
                ->order($sort, $order)
                ->paginate($limit);

        } else {
            $adminId = $this->auth->id;

            $list = $this->model
                ->with(['category', 'subcategory'])
                ->where($where)
                ->whereIn('id', function ($query) use ($adminId) {
                    $query->name('admin_project')
                        ->where('admin_id', $adminId)
                        ->field('project_id');
                })
                ->order($sort, $order)
                ->paginate($limit);
        }

        // ===== 旧逻辑：通过 task 关联 toolchain_vid 获取 tx_id（区块链编号同步恢复后可切换回来）=====
        // $ids = array_column($list->items(), 'id');
        // $txMap = $this->getChainTxMap($ids);
        //
        // $list->each(function ($item) use ($txMap) {
        //     $txData = $txMap[$item['id']] ?? [];
        //     $item['tx_id'] = $txData['tx_id'] ?? '';
        //     $item['task_id'] = $txData['task_id'] ?? '';
        //     // 一级分类名称
        //     $item['category_name'] = $item->category ? $item->category->name : '无';
        //     // 二级分类名称
        //     $item['sub_category_name'] = $item->subcategory ? $item->subcategory->name : '无';
        //     //intro,events去掉html标签
        //     $item['intro'] = strip_tags($item['intro']);
        //     $item['events'] = strip_tags($item['events']);
        // });

        // ===== 新逻辑：直接从 project.tx_id 字段获取 =====
        $list->each(function ($item) {
            $item['tx_id'] = $item['tx_id'] ?? '';
            $item['task_id'] = '';
            // 一级分类名称
            $item['category_name'] = $item->category ? $item->category->name : '无';
            // 二级分类名称
            $item['sub_category_name'] = $item->subcategory ? $item->subcategory->name : '无';
            //intro,events去掉html标签
            $item['intro'] = strip_tags($item['intro']);
            $item['events'] = strip_tags($item['events']);
        });

        $result = ['total' => $list->total(), 'rows' => $list->items()];
        return json($result);
    }

    public function download_cert()
    {
        if (false === $this->request->isPost()) {
            $id = $this->request->get('id');
            $this->view->assign('id', $id);
            return $this->view->fetch();
        }
        $createtime = $this->request->post('createtime');
        $id = $this->request->post('id');
        if (empty($createtime)) {
            $this->error('请选择创建时间范围');
        }
        $timeArr = explode(' - ', $createtime);
        if (count($timeArr) !== 2) {
            $this->error('时间格式不正确');
        }
        $startTime = strtotime($timeArr[0]);
        $endTime = strtotime($timeArr[1]);

        // 换算标准：默认 1.11，最多保留两位小数，必须 > 0
        $conversionStandard = $this->request->post('conversion_standard', 1.11);
        $conversionStandard = is_numeric($conversionStandard) ? (float)$conversionStandard : 1.11;
        if ($conversionStandard <= 0) {
            $this->error('换算标准必须大于 0');
        }
        $conversionStandard = round($conversionStandard, 2);

        $adminId = $this->auth->id;
        $groups = $this->auth->getGroups();
        $hasGroupId1 = in_array(1, array_column($groups, 'group_id'));

        $taskWhere = 'task.status=2 AND task.deletetime IS NULL';

        if (!$hasGroupId1) {
            $projectIds = Db::name('admin_project')
                ->where('admin_id', $adminId)
                ->column('project_id');
            $taskWhere .= ' AND task.project_id IN (' . implode(',', $projectIds) . ')';
        }

        if ($id) {
            $taskWhere .= ' AND task.project_id = ' . intval($id);
        }

        $activityCount = Db::name('task')
            ->alias('task')
            ->where($taskWhere)
            ->where('task.id', 'exp', Db::raw('= task.root_task_id'))
            ->where('task.createtime', '>=', $startTime)
            ->where('task.createtime', '<=', $endTime)
            ->count();

        $totalWeight = Db::name('task')
            ->alias('task')
            ->where($taskWhere)
            ->where('task.weight', '>', 0)
            ->where('task.createtime', '>=', $startTime)
            ->where('task.createtime', '<=', $endTime)
            ->sum('task.weight');

        $totalWeight = $totalWeight ? round($totalWeight, 2) : 0;

        if ($activityCount == 0 && $totalWeight == 0) {
            $this->error('该时间段内没有活动数据和回收数据');
        }

        $projectName = '';
        $categoryName = '';
        $subCategoryName = '';
        $txId = '';
        if ($id) {
            $project = Db::name('project')->where('id', $id)->field('name, category_id, sub_category_id, tx_id')->find();
            $projectName = $project['name'] ?? '';

            if (!empty($project['category_id'])) {
                $categoryName = Db::name('category')->where('id', $project['category_id'])->value('name');
            }

            if (!empty($project['sub_category_id'])) {
                $subCategoryName = Db::name('category')->where('id', $project['sub_category_id'])->value('name');
            }

            // ===== 新逻辑：直接从 project.tx_id 字段获取（与列表、新增保持一致）=====
            $txId = $project['tx_id'] ?? '';

            // ===== 旧逻辑：通过 task 关联 toolchain_vid 获取 tx_id（区块链同步恢复后可切换回来）=====
            // $chainRecord = Db::name('toolchain_vid')
            //     ->alias('vid')
            //     ->join('task task', 'task.id = vid.task_id')
            //     ->where('task.project_id', $id)
            //     ->where('task.is_chain', 1)
            //     ->where('task.deletetime', null)
            //     ->order('vid.id', 'desc')
            //     ->value('vid.tx_id');
            // $txId = $chainRecord ?? '';
        }

        $service = new \app\service\ChainImageService();
        $result = $service->createStatImage([
            'start_date' => $timeArr[0],
            'end_date' => $timeArr[1],
            'activity_count' => $activityCount,
            'total_weight' => $totalWeight,
            'project_name' => $projectName,
            'category_name' => $categoryName,
            'sub_category_name' => $subCategoryName,
            'tx_id' => $txId,
            'conversion_standard' => $conversionStandard
        ]);

        if ($result['code'] != 1) {
            $this->error('图片生成失败');
        }

        $imageUrl = $result['data']['url'];
        $filename = '统计证书_' . $result['data']['filename'];

        return $this->success('获取成功', null, [
            'url' => $imageUrl,
            'filename' => $filename
        ]);
    }

    private function getChainTxMap($ids)
    {
        if (empty($ids)) {
            return [];
        }

        // 构建子查询：获取每个project_id的最大task_id
        $subQuery = Db::name('task')
            ->field('project_id, MAX(id) as max_task_id')
            ->where('project_id', 'in', $ids)
            ->where('is_chain', 1)
            ->where('deletetime', null)
            ->group('project_id')
            ->buildSql();

        // 主查询
        $result = Db::name('task')
            ->alias('task')
            ->field('task.project_id, task.id as task_id, CHAIN.tx_id')
            ->join('sw_toolchain_vid CHAIN', 'CHAIN.task_id = task.id')
            ->join([$subQuery => 'latest'], 'task.project_id = latest.project_id AND task.id = latest.max_task_id')
            ->where('task.project_id', 'in', $ids)
            ->where('task.is_chain', 1)
            ->where('task.deletetime', null)
            ->order('task.project_id')
            ->select();

        $map = [];
        foreach ($result as $item) {
            $map[$item['project_id']] = $item;
        }

        return $map;
    }


    public function add()
    {
        if (false === $this->request->isPost()) {
            return $this->view->fetch();
        }
        $params = $this->request->post('row/a');
        if (empty($params)) {
            $this->error(__('Parameter %s can not be empty', ''));
        }
        $params = $this->preExcludeFields($params);

        if ($this->dataLimit && $this->dataLimitFieldAutoFill) {
            $params[$this->dataLimitField] = $this->auth->id;
        }

        // 字段validate验证
        $result = $this->validate($params,'Project');
        if(true !== $result){
            $this->error($result);
        }

        $collector = $this->getCollector($this->request->post('collector/a'));

        // ===== 临时逻辑：随机分配区块链编号（区块链功能暂停期间使用）=====
        // 背景：区块链上链功能已暂停，新增项目无法通过正常的 task → toolchain_vid 流程获取 tx_id
        // 做法：从 sw_toolchain_vid 表中已有 tx_id 的记录里随机取一个，写入 project.tx_id
        // 注意：当区块链上链功能恢复后，应删除此段代码，改回通过 getChainTxMap 关联查询获取 tx_id
        $count = Db::name('toolchain_vid')
            ->where('tx_id', '<>', '')
            ->whereNotNull('tx_id')
            ->count();
        if ($count > 0) {
            $randomOffset = mt_rand(0, $count - 1);
            $randomTxId = Db::name('toolchain_vid')
                ->where('tx_id', '<>', '')
                ->whereNotNull('tx_id')
                ->field('tx_id')
                ->limit($randomOffset, 1)
                ->select();
            if (!empty($randomTxId)) {
                $params['tx_id'] = $randomTxId[0]['tx_id'];
            }
        }
        // ===== 临时逻辑结束 =====

        $result = false;
        Db::startTrans();
        try {
            $result = $this->model->validateFailException(true)->allowField(true)->save($params);

            $projectId = $this->model->id;

            // 关联采集人员
            (new \app\admin\model\ProjectCollector())->saveAllProjectCollector($projectId, $collector);

            Db::commit();
        } catch (ValidateException|PDOException|Exception $e) {
            Db::rollback();
            $this->error($e->getMessage());
        }
        if ($result === false) {
            $this->error(__('No rows were inserted'));
        }
        $this->success();
    }

    public function edit($ids = null)
    {
        $row = $this->model->get($ids);
        if (!$row) {
            $this->error(__('No Results were found'));
        }
        $adminIds = $this->getDataLimitAdminIds();
        if (is_array($adminIds) && !in_array($row[$this->dataLimitField], $adminIds)) {
            $this->error(__('You have no permission'));
        }

        $collectorModel = new \app\admin\model\ProjectCollector();
        if (false === $this->request->isPost()) {
            $this->view->assign('row', $row);

            // 查询采集人员
            $collector = (new \app\admin\model\ProjectCollector())->getAllProjectCollector($ids);

            $this->view->assign('collector', $collector);

            return $this->view->fetch();
        }
        $params = $this->request->post('row/a');
        if (empty($params)) {
            $this->error(__('Parameter %s can not be empty', ''));
        }
        $params = $this->preExcludeFields($params);

        // 字段validate验证
        $result = $this->validate($params,'Project');
        if(true !== $result){
            $this->error($result);
        }

        $collector = $this->getCollector($this->request->post('collector/a'));

        $result = false;
        Db::startTrans();
        try {
            $result = $row->allowField(true)->save($params);

            $projectId = $row->id;

            (new \app\admin\model\ProjectCollector())->saveAllProjectCollector($projectId, $collector);

            Db::commit();
        } catch (ValidateException|PDOException|Exception $e) {
            Db::rollback();
            $this->error($e->getMessage());
        }
        if (false === $result) {
            $this->error(__('No rows were updated'));
        }
        $this->success();
    }


    private function getCollector($collector)
    {
        if (!$collector) {
            $this->error('请选择项目采集人员');
        }

        $mobileList = [];
        $roleGroup = ['start' => '发起方', 'process' => '处理方', 'end' => '终结方'];
        foreach ($roleGroup as $type => $title) {
            if ($type == 'end' || $type == 'process') {
                if (empty($collector[$type])) {
                    // 跳过循环
                    continue;
                }
                $collectorList = $collector[$type]['project_collector'] ?? '';
                $collectorList = $collectorList == '[]' ? '' : $collectorList;
                if (empty($collectorList)) {
                    $collector[$type]['project_collector'] = []; // 赋空数组
                    continue;
                }
            } else {
                if (empty($collector[$type])) {
                    $this->error('请选择项目' . $title . '人员');
                }
                // 验证必填字段
                $collectorList = $collector[$type]['project_collector'] ?? '';
                $collectorList = $collectorList == '[]' ? '' : $collectorList;
                if (empty($collectorList)) {
                    $this->error('请选择项目' . $title . '人员');
                }
            }

            // $collectorList,json转数组
            $collectorList = json_decode($collectorList, 1);
            $collector[$type]['project_collector'] = $collectorList;

            foreach ($collectorList as $index => $item) {
                if (empty(trim($item['name'] ?? ''))) {
                    $this->error("《 $title 》第" . ($index + 1) . "位采集人员姓名不能为空");
                }

                if (empty(trim($item['mobile'] ?? ''))) {
                    $this->error("《 $title 》第" . ($index + 1) . "位采集人员手机号不能为空");
                }

                // 可选：手机号格式验证
                if (!preg_match('/^1[3-9]\d{9}$/', $item['mobile'])) {
                    $this->error("《 $title 》第" . ($index + 1) . "位采集人员手机号格式不正确");
                }

                $mobileList[] = $item['mobile'];
            }
        }

        // 验证手机号唯一性
        $uniqueMobiles = array_unique($mobileList);
        if (count($mobileList) !== count($uniqueMobiles)) {
            $duplicates = array_diff_assoc($mobileList, $uniqueMobiles);
            $this->error('手机号重复: ' . implode(', ', array_unique($duplicates)));
        }

        return $collector;
//        $collector = json_decode($collector, 1);
//        $roleIds = array_column($collector, 'role_id');
//        if (empty($roleIds)) {
//            $this->error('请选择项目采集人员角色');
//        }
//
//        $roleModel = new \app\admin\model\Role();
//        // 判断采集角色是否包含所有角色类型
//        $checkAllType = $roleModel->checkAllType($roleIds);
//        if (!$checkAllType) {
//            $this->error('项目采集需配备完整的流程角色');
//        }
//
//        // 验证必填字段
//        foreach ($collector as $index => $item) {
//            if (empty(trim($item['name'] ?? ''))) {
//                $this->error("第" . ($index + 1) . "位采集人员姓名不能为空");
//            }
//
//            if (empty(trim($item['mobile'] ?? ''))) {
//                $this->error("第" . ($index + 1) . "位采集人员手机号不能为空");
//            }
//
//            // 可选：手机号格式验证
//            if (!preg_match('/^1[3-9]\d{9}$/', $item['mobile'])) {
//                $this->error("第" . ($index + 1) . "位采集人员手机号格式不正确");
//            }
//        }
//
//        // 验证手机号唯一性
//        $mobiles = array_column($collector, 'mobile');
//        $uniqueMobiles = array_unique($mobiles);
//
//        if (count($mobiles) !== count($uniqueMobiles)) {
//            $duplicates = array_diff_assoc($mobiles, $uniqueMobiles);
//            $this->error('手机号重复: ' . implode(', ', array_unique($duplicates)));
//        }
//
//        // 获取角色类型映射
//        $roleTypeMap = $roleModel->getTypeMapByIds($roleIds);
//
//        $firstRoleId = $collector[0]['role_id'] ?? null;
//        $lastRoleId = end($collector)['role_id'] ?? null;
//
//        if ($firstRoleId && ($roleTypeMap[$firstRoleId] ?? null) !== 'initiator') {
//            $this->error('发起方应设置在项目采集人员列表的第一个位置');
//        }
//
//        if ($lastRoleId && ($roleTypeMap[$lastRoleId] ?? null) !== 'finalizer') {
//            $this->error('终结方应设置在项目采集人员列表的最后一个位置');
//        }
//
//        return $collector;
    }

    public function user_project()
    {
        //设置过滤方法
        $this->request->filter(['strip_tags', 'trim']);

        $mobile = $this->request->get('mobile');

        if (false === $this->request->isAjax()) {
            $this->view->assign('mobile', $mobile);
            return $this->view->fetch();
        }
        //如果发送的来源是 Selectpage，则转发到 Selectpage
        if ($this->request->request('keyField')) {
            return $this->selectpage();
        }

        [$where, $sort, $order, $offset, $limit] = $this->buildparams();
        $list = $this->model->alias('project')
            ->join('project_collector pc', 'project.id = pc.project_id')
            ->field('project.*')
            ->where('pc.mobile', $mobile)
            ->where($where)
            ->order($sort, $order)
            ->paginate($limit);
        $result = ['total' => $list->total(), 'rows' => $list->items()];
        return json($result);
    }
}
