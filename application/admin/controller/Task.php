<?php

namespace app\admin\controller;

use app\admin\model\TaskLog;
use app\common\controller\Backend;
use app\common\model\ToolchainVid;
use Exception;
use fast\Tree;
use think\Db;
use think\exception\PDOException;
use think\exception\ValidateException;

/**
 * 回收项目管理
 *
 * @icon fa fa-circle-o
 */
class Task extends Backend
{

    /**
     * Task模型对象
     * @var \app\admin\model\Task
     */
    protected $model = null;
    protected $roleMap;

    public function _initialize()
    {
        parent::_initialize();
        $this->model = new \app\admin\model\Task;
        $this->view->assign("statusList", $this->model->getStatusList());
        $this->assignconfig("statusList", $this->model->getStatusList());
        $this->view->assign("typeList", $this->model->getTypeList());

        $this->roleMap = (new \app\common\model\Role())::getMap();
        $this->assignconfig('roleMap', $this->roleMap);

        $categoryModel = new \app\admin\model\Category();
        $categoryList = $categoryModel->getParentMap();
        $subCategoryList = $categoryModel->getSubMap();
        $this->view->assign("categoryList", $categoryList);
        $this->assignconfig("categoryList", $categoryList);
        $this->view->assign("subCategoryList", $subCategoryList);
        $this->assignconfig("subCategoryList", $subCategoryList);

        // 当前登录账号ID
        $this->assignconfig("admin", ['id' => $this->auth->id]);
        $this->view->assign("admin", ['id' => $this->auth->id]);
    }

    /**
     * 查看
     */
//    public function index()
//    {
//        //当前是否为关联查询
//        $this->relationSearch = false;
//        //设置过滤方法
//        $this->request->filter(['strip_tags', 'trim']);
//        if (!$this->request->isAjax()) {
//            return $this->view->fetch();
//        }
//
//        [$where, $sort, $order, $offset, $limit] = $this->buildparams();
//
//        // 1. 获取当前页主数据
//        $mainList = $this->model
//            ->where($where)
//            ->where('root_task_id', 0)
//            ->field('id')
//            ->order($sort, $order)
//            ->limit($offset, $limit)
//            ->select();
//
//        $total = $this->model->where($where)->where('root_task_id', 0)->count();
//
//        $mainList = collection($mainList)->toArray();
//        $mainIds = array_column($mainList, 'id');
//        if (empty($mainIds)) {
//            return json(['total' => $total, 'rows' => []]);
//        }
//
//        // 2. 查询主节点 + 子节点
//        $allNodes = $this->model
//            ->with('project')
//            ->where($where)           // 原始条件（主节点）
//            ->where(function ($query) use ($mainIds) {
//                // 子节点
//                $query->where('root_task_id', 'in', $mainIds)->whereOr('task.id', 'in', $mainIds);
//            })
//            ->order('task.id desc')
//            ->select();
//
//        // 提取projectIds
//        $projectIds = array_unique(array_column($allNodes, 'project_id'));
//        // 获取项目分类map
//        $projectCategoryMap = (new \app\admin\model\Project())->getCategoryMap($projectIds);
//        foreach ($allNodes as &$item) {
//            $projectId = $item->project_id;
//            $item['project_category_name'] = $projectCategoryMap[$projectId]['category_name'] ?? '';
//            $item['project_sub_category_name'] = $projectCategoryMap[$projectId]['category_name'] ?? '';
//        }
//
//        $allNodes = collection($allNodes)->toArray();
//
//        // 3. 构建树
//        $tree = Tree::instance();
//        $tree->init($allNodes, 'root_task_id');  // pid 是父级字段
//
//        $treeList = $tree->getTreeList($tree->getTreeArray(0), 'collector_name');
//
//        return json([
//            'total' => $total,
//            'rows' => $treeList
//        ]);
//    }
//筛选条件：项目一级分类筛选、项目二级分类筛选、项目名称搜索框、采集人员名称输入框、
//省份（筛选省份之后动态展现当前省份下拥有数据的城市）、时间筛选（默认时间筛选颗粒度为月，可切换为周、年）。
// 导出：点击导出功能，导出当前筛选条件下数据列表。

    public function index()
    {
        $this->relationSearch = false;
        $this->request->filter(['strip_tags', 'trim']);

        if (!$this->request->isAjax()) {
            return $this->fetch();
        }

        $filter = $this->request->get("filter", '');
        $filter = (array)json_decode($filter, true);
        $collector_search = $filter['collector_name'] ?? '';

        // buildparams() 返回 [$where, $sort, $order, $offset, $limit]
        list($where, $sort, $order, $offset, $limit) = $this->buildparams();

        // 获取当前模型表名（如 'task'）
        $tableName = $this->model->getTable();
        $alias = 'task';

        // ======== Step 1: 构建UNION查询（包含权限条件） ========
        $unionQuery = Db::table($tableName . ' ' . $alias)
            ->alias($alias)
            ->join('project', 'project.id = ' . $alias . '.project_id', 'LEFT');

        // 添加权限条件
        if ($this->auth->isSuperAdmin() == false) {
            $unionQuery->join('admin_project ap', 'task.project_id = ap.project_id and ap.admin_id = ' . $this->auth->id);
        }

        $unionQuery->field('DISTINCT ' . $alias . '.id')
            ->where($alias . '.pid', 0)
            ->where($where)
            ->union(function ($query) use ($tableName, $where) {
                $alias = 'task';
                $query->table($tableName . ' ' . $alias)
                    ->alias($alias)
                    ->join('project', 'project.id = ' . $alias . '.project_id', 'LEFT');

                // 第二个UNION查询也要添加权限条件
                if ($this->auth->isSuperAdmin() == false) {
                    $query->join('admin_project ap', 'task.project_id = ap.project_id and ap.admin_id = ' . $this->auth->id);
                }

                $query->field('DISTINCT ' . $alias . '.pid AS id')
                    ->where($alias . '.pid', '>', 0)
                    ->where($where);
            }, true);

        // ======== Step 2: buildSql() 生成子查询 ========
        $parentSubQuery = $unionQuery->group('id')->buildSql();

        // ======== Step 3: 分页查询父ID ========
        $paginatedParentIds = Db::table("({$parentSubQuery}) AS tmp")
            ->order('id DESC')  // 排序放在这里
            ->limit($offset, $limit)
            ->column('DISTINCT id');
        if (empty($paginatedParentIds)) {
            return json(['total' => 0, 'rows' => []]);
        }

        // ======== Step 3: 查询总记录数（用于前端分页）========
        // 注意：TP5 中不能直接对 buildSql 的结果 count，需再包一层
        $totalSql = "SELECT COUNT(DISTINCT id) AS count FROM ({$parentSubQuery}) AS t";
        $totalRes = Db::query($totalSql);
        $total = (int)$totalRes[0]['count'];

        // ======== Step 4: 查询这些父任务 + 满足条件的子任务 ========
        $allNodesQuery = $this->model->alias($alias)->with('project');
        if ($this->auth->isSuperAdmin() == false) {
            $allNodesQuery->join('admin_project ap', 'task.project_id = ap.project_id and ap.admin_id = ' . $this->auth->id);
        }
        $allNodes = $allNodesQuery->where(function ($query) use ($paginatedParentIds) {
            $query->where('task.id', 'in', $paginatedParentIds)
                ->whereOr('task.pid', 'in', $paginatedParentIds);
        })
            ->removeOption('soft_delete')
            ->order('task.id DESC')
            ->select();

        $allNodes = collection($allNodes)->toArray();

        // ======== Step 5: 对数据进行排序处理 ========
        // 分离主任务和子任务
        $parentTasks = [];
        $childTasks = [];

        foreach ($allNodes as $item) {
            if ($item['pid'] == 0) {
                // 主任务
                $parentTasks[] = $item;
            } else {
                // 子任务
                $childTasks[] = $item;
            }
        }

        // 主任务按ID倒序排序
        usort($parentTasks, function ($a, $b) {
            return $b['id'] - $a['id'];
        });

        // 子任务按ID正序排序
        usort($childTasks, function ($a, $b) {
            return $a['id'] - $b['id'];
        });

        // 重新合并数组：先主任务（倒序），后子任务（正序）
        $allNodes = array_merge($parentTasks, $childTasks);

        // ======== Step 6: 补充项目分类信息 ========
        // 查询修改日志
        $taskIds = array_unique(array_column($allNodes, 'id'));
        $logMap = $this->getTaskLogMap($taskIds);
        // 查询任务的区块链编号
        $blockchainMap = $this->getTaskBlockchainMap($taskIds);

        foreach ($allNodes as &$item) {
            $item['weight'] = $item['weight'] ? $item['weight'] . ' Kg' : '/';
            $item['events'] = $item['events'] ?? '/';
            $item['collector_search'] = 0;
            if (!empty($collector_search) && !empty($item['collector_name']) &&
                strpos($item['collector_name'], $collector_search) !== false) {
                $item['collector_search'] = 1;
            }

            $item['task']['createtime'] = $item['createtime'];

            // 补充修改日志
            $item['remark'] = $logMap[$item['id']] ?? [];

            // 区块链编号
            $item['tx_id'] = $blockchainMap[$item['id']] ?? '';

            $item['collector_role_name'] = $this->roleMap[$item['collector_role_id']] ??  '';
        }

        // ======== Step 6: 构建树形结构 ========
        $tree = Tree::instance();
        $tree->init($allNodes, 'pid');
        $treeList = $tree->getTreeList($tree->getTreeArray(0), 'collector_role_name');

        return json([
            'total' => $total,
            'rows' => $treeList
        ]);
    }


    //        $projectCategoryMap = (new \app\admin\model\Project())->getCategoryMap($projectIds);
    //
    //        foreach ($allNodes as &$item) {
    //            $projectId = $item->project_id;
    //            $item['project_category_name'] = $projectCategoryMap[$projectId]['category_name'] ?? '';
    //            $item['project_sub_category_name'] = $projectCategoryMap[$projectId]['sub_category_name'] ?? '';
    //        }
    //
    //        $allNodes = collection($allNodes)->toArray();
    //
    //        // ======== Step 7: 构建树形结构 ========
    //        $tree = Tree::instance();
    //        $tree->init($allNodes, 'root_task_id');  // root_task_id 是父级字段
    //        $treeList = $tree->getTreeList($tree->getTreeArray(0), 'collector_name'); // collector_name 是显示字段


    private function getTaskLogMap($taskIds)
    {
        $subQuery = TaskLog::whereIn('task_id', $taskIds)
            ->field('task_id, content, createtime, @row_number := IF(@current_task = task_id, @row_number + 1, 1) as row_number, @current_task := task_id')
            ->order('createtime', 'desc')
            ->buildSql();

        $logList = TaskLog::table($subQuery . ' as ranked')
            ->where('row_number', '<=', 10)
            ->field('task_id, content')
            ->select();

        $logMap = [];
        foreach ($logList as $logItem) {
            $taskId = $logItem['task_id'];
            $logMap[$taskId] = ($logMap[$taskId] ?? '') . '<div>' . $logItem['content'] . '</div>';
        }

        return $logMap;
    }

    private function getTaskBlockchainMap($taskIds)
    {
        $blockchainMap = ToolchainVid::whereIn('task_id', $taskIds)->column('tx_id', 'task_id');
        return $blockchainMap;
    }

    public function selectpage()
    {
        return parent::selectpage();
    }

    public function edit($ids = null)
    {
        $row = $this->model->removeOption('soft_delete')->find($ids);
        if (!$row) {
            $this->error(__('No Results were found'));
        }
        $adminIds = $this->getDataLimitAdminIds();
        if (is_array($adminIds) && !in_array($row[$this->dataLimitField], $adminIds)) {
            $this->error(__('You have no permission'));
        }
        if (false === $this->request->isPost()) {

            // 查询修改日志
            $logList = TaskLog::where('task_id', $row->id)->order('createtime', 'desc')->limit(10)->select();
            $this->view->assign('logList', $logList);


            $this->view->assign('row', $row);
            return $this->view->fetch();
        }
        $params = $this->request->post('row/a');
        if (empty($params)) {
            $this->error(__('Parameter %s can not be empty', ''));
        }
        $params = $this->preExcludeFields($params);

        // 验证有没有修改内容，如没有修改内容，则提示
        if ($this->validateUpdateField($row->getData(), $params)) {
            $this->error(__('内容未修改，请调整后提交'));
        }

        $result = false;
        Db::startTrans();
        try {
            list($username, $remark) = $this->getRemark($row, $params);
            $params['remark'] = $remark;
            $oldImage = $row->image;

            $result = $row->allowField(true)->save($params);

            // 保存修改记录
            TaskLog::insert([
                'task_id' => $row->id,
                'content' => $remark,
                'operator' => $this->auth->id,
                'operator_name' => $username,
                'old_image' => $oldImage,
                'new_image' => $params['image'] ?? '',
                'createtime' => time(),
            ]);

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

    private function validateUpdateField($oldData, $newData)
    {
        $changes = [
            'project_id', 'user_id',
            'dispatcher_name', 'dispatcher_role_id',
            'collector_name', 'collector_role_id',
            'collector_mobile', 'status', 'type',
            'previous_task_id', 'root_task_id',
            'dispatch_time', 'collection_address',
            'weight', 'image'
        ];
        foreach ($changes as $field) {
            $oldValue = $oldData[$field] ?? null;
            $newValue = $newData[$field] ?? null;

            // 特殊处理时间字段
            if ($field === 'dispatch_time' && isset($newValue)) {
                $newValue = is_numeric($newValue) ? $newValue : strtotime($newValue);
            }
            if ($oldValue != $newValue) {
                return false;
            }
        }

        // 没有任何修改
        return true;
    }

    private function getRemark($row, $params)
    {
        $changes = [];
        $userInfo = $this->auth->getUserInfo();
        $username = $userInfo['username'] ?? '未知用户';

        // 定义字段映射和对应的描述
        $fieldMappings = [
            'project_id' => [
                'description' => '项目',
                'model' => \app\admin\model\Project::class,
                'field' => 'name'
            ],
            'user_id' => [
                'description' => '采集人员',
                'model' => \app\admin\model\User::class,
                'field' => 'nickname'
            ],
            'dispatcher_name' => [
                'description' => '派发人姓名',
                'model' => null
            ],
            'dispatcher_role_id' => [
                'description' => '派发人角色',
                'model' => \app\admin\model\Role::class,
                'field' => 'name'
            ],
            'collector_name' => [
                'description' => '采集人员姓名',
                'model' => null
            ],
            'collector_role_id' => [
                'description' => '采集人员角色',
                'model' => \app\admin\model\Role::class,
                'field' => 'name'
            ],
            'collector_mobile' => [
                'description' => '采集人员手机',
                'model' => null
            ],
            'status' => [
                'description' => '任务状态',
                'options' => $this->model->getStatusList()
            ],
            'type' => [
                'description' => '任务类型',
                'options' => $this->model->getTypeList()
            ],
            'previous_task_id' => [
                'description' => '上一个流程的任务ID',
                'model' => null
            ],
            'root_task_id' => [
                'description' => '主任务ID',
                'model' => null
            ],
            'dispatch_time' => [
                'description' => '派发时间',
                'model' => null,
                'format' => 'datetime'
            ],
            'collection_address' => [
                'description' => '采集地址',
                'model' => null
            ],
            'weight' => [
                'description' => '重量',
                'model' => null
            ],
            'image' => [
                'description' => '图片',
                'model' => null
            ]
        ];

        // 批量处理字段变更检测
        foreach ($fieldMappings as $field => $config) {
            $oldValue = $row[$field] ?? null;
            $newValue = $params[$field] ?? null;

            // 特殊处理时间字段
            if ($field === 'dispatch_time' && isset($newValue)) {
                $newValue = is_numeric($newValue) ? $newValue : strtotime($newValue);
            }

            if ($oldValue != $newValue) {
                if ($field == 'image') {
                    $changes[] = " 修改了图片";
                } else {
                    $oldText = $this->getFieldDisplayValue($oldValue, $config);
                    $newText = $this->getFieldDisplayValue($newValue, $config);

                    $changes[] = " 修改{$config['description']}，由 {$oldText} 改为 {$newText}";
                }
            }
        }

        if (empty($changes)) {
            return "{$username}于" . date('Y-m-d H:i') . "修改。";
        }

        $remark = "{$username}于" . date('Y-m-d H:i') . implode('，', $changes) . '。';
        return [$username, $remark];
    }

    /**
     * 获取字段的显示值
     */
    private function getFieldDisplayValue($value, $config)
    {
        if ($value === null || $value === '') {
            return '空';
        }

        // 处理选项列表
        if (isset($config['options'])) {
            return $config['options'][$value] ?? $value;
        }

        // 处理模型关联
        if (isset($config['model']) && $config['model'] && is_numeric($value)) {
            $model = new $config['model']();
            $result = $model->where('id', $value)->value($config['field']);
            return $result ?? $value;
        }

        // 处理时间格式
        if (isset($config['format']) && $config['format'] === 'datetime' && is_numeric($value)) {
            return date('Y-m-d H:i', $value);
        }

        return $value;
    }

//    private function getRemark($row, $params)
//    {
//        // 例：Amind于2025-09-01 12:00 修改采集人员角色，由A改为B
//
//        $remark = '';
//        //修改xxx，由A改为B。对比row和 params
//        if ($row['project_id'] != $params['project_id']) {
//            $project = (new \app\admin\model\Project())->whereIn('id', [$row['project_id'], $params['project_id']])
//                ->column('name', 'id');
//            $remark .= '修改项目，由' . ($project[$row['project_id']] ?? '') . '改为' . ($project[$params['project_id']] ?? '') . '。';
//        }
//
//        //user_id
//        if ($row['user_id'] != $params['user_id']) {
//            $user = (new \app\admin\model\User())->whereIn('id', [$row['user_id'], $params['user_id']])
//                ->column('nickname', 'id');
//            $remark .= '修改采集人员，由' . ($user[$row['user_id']] ?? '') . '改为' . ($user[$params['user_id']] ?? '') . '。';
//        }
//        //dispatcher_name
//        if ($row['dispatcher_name'] != $params['dispatcher_name']) {
//            $remark .= '修改派发人姓名，由' . ($row['dispatcher_name'] ?? '') . '改为' . ($params['dispatcher_name'] ?? '') . '。';
//        }
//        //dispatcher_role_id
//        if ($row['dispatcher_role_id'] != $params['dispatcher_role_id']) {
//            $role = (new \app\admin\model\Role())->whereIn('id', [$row['dispatcher_role_id'], $params['dispatcher_role_id']])
//                ->column('name', 'id');
//            $remark .= '修改派发人角色:，由' . ($role[$row['dispatcher_role']] ?? '') . '改为' . ($role[$params['dispatcher_role']] ?? '') . '。';
//        }
//        //collector_name
//        if ($row['collector_name'] != $params['collector_name']) {
//            $remark .= '修改采集人员姓名，由' . ($row['collector_name'] ?? '') . '改为' . ($params['collector_name'] ?? '') . '。';
//        }
//        //collector_role_id
//        if ($row['collector_role_id'] != $params['collector_role_id']) {
//            $role = (new \app\admin\model\Role())->whereIn('id', [$row['collector_role_id'], $params['collector_role_id']])
//                ->column('name', 'id');
//            $remark .= '修改采集人员角色:，由' . ($role[$row['collector_role']] ?? '') . '改为' . ($role[$params['collector_role']] ?? '') . '。';
//        }
//
//        //collector_mobile
//        if ($row['collector_mobile'] != $params['collector_mobile']) {
//            $remark .= '修改采集人员手机，由' . ($row['collector_mobile'] ?? '') . '改为' . ($params['collector_mobile'] ?? '') . '。';
//        }
//        //status
//        if ($row['status'] != $params['status']) {
//            $statusList = $this->model->getStatusList();
//            $remark .= '修改任务状态，由' . ($statusList[$row['status']] ?? '') . '改为' . ($statusList[$params['status']] ?? '') . '。';
//        }
//        //type
//        if ($row['type'] != $params['type']) {
//            $typeList = $this->model->getTypeList();
//            $remark .= '修改任务类型，由' . ($typeList[$row['type']] ?? '') . '改为' . ($typeList[$params['type']] ?? '') . '。';
//        }
//        //previous_task_id
//        if ($row['previous_task_id'] != $params['previous_task_id']) {
//            $remark .= '修改上一个流程的任务ID，由' . ($row['previous_task_id'] ?? '') . '改为' . ($params['previous_task_id'] ?? '') . '。';
//        }
//        //root_task_id
//        if ($row['root_task_id'] != $params['root_task_id']) {
//            $remark .= '修改主任务ID，由' . ($row['root_task_id'] ?? '') . '改为' . ($params['root_task_id'] ?? '') . '。';
//        }
//        //dispatch_time
//        if ($row['dispatch_time'] != strtotime($params['dispatch_time'])) {
//            $remark .= '修改派发时间，由' . (date('Y-m-d H:i', $row['dispatch_time']) ?? '') . '改为' . ($params['dispatch_time'] ?? '') . '。';
//        }
//        //collection_address
//        if ($row['collection_address'] != $params['collection_address']) {
//            $remark .= '修改采集地址，由' . ($row['collection_address'] ?? '') . '改为' . ($params['collection_address'] ?? '') . '。';
//        }
//        //weight
//        if ($row['weight'] != $params['weight']) {
//            $remark .= '修改重量，由' . ($row['weight'] ?? '') . '改为' . ($params['weight'] ?? '') . '。';
//        }
//
//        // 当前登录用户名称
//        $userinfo = $this->auth->getUserInfo();
//        $username = $userinfo['username'];
//
//        $remarkTime = $username . '于' . date('Y-m-d H:i');
//
//        $remark = empty($remark) ? '修改。' : $remark;
//
//        return $remarkTime . $remark;
//    }


    public function del($ids = null)
    {
        if (false === $this->request->isPost()) {
            $this->error(__("Invalid parameters"));
        }
        $ids = $ids ?: $this->request->post("ids");
        if (empty($ids)) {
            $this->error(__('Parameter %s can not be empty', 'ids'));
        }
        $pk = $this->model->getPk();
        $adminIds = $this->getDataLimitAdminIds();
        if (is_array($adminIds)) {
            $this->model->where($this->dataLimitField, 'in', $adminIds);
        }
        $list = $this->model->where($pk, 'in', $ids)->select();

        $count = 0;
        Db::startTrans();
        try {

            // 当前登录用户名称
            $userInfo = $this->auth->getUserInfo();
            $username = $userInfo['username'] ?? '未知用户';

            foreach ($list as $item) {
                $remark = $this->getDeleteRemark($username);
                $item->save(['remark' => $remark]);
                $count += $item->delete();

                // 保存修改记录
                TaskLog::insert([
                    'task_id' => $item->id,
                    'content' => $remark,
                    'operator' => $this->auth->id,
                    'operator_name' => $username,
                    'createtime' => time(),
                ]);
            }
            Db::commit();
        } catch (PDOException|Exception $e) {
            Db::rollback();
            $this->error($e->getMessage());
        }
        if ($count) {
            $this->success();
        }
        $this->error(__('No rows were deleted'));
    }

    private function getDeleteRemark($username)
    {
        return $username . '于' . date('Y-m-d H:i') . '删除。';
    }
}
