<?php

namespace app\api\controller;

use app\api\service\TaskCreateService;
use app\api\service\TaskTransferService;
use app\common\controller\Api;
use app\common\model\Category as CategoryModel;
use app\common\model\Role as RoleModel;
use app\common\model\TaskRecord as TaskRecordModel;
use think\Db;

class Task extends Api
{

    protected $noNeedRight = ['*'];

    public function list()
    {
        $page = $this->request->post('page', 1);
        $page = empty($page) ? 1 : $page;
        $limit = $this->request->post('limit', 10);
        $limit = empty($limit) ? 10 : $limit;
        $keyword = $this->request->post('keyword', '');
        $projectType = $this->request->post('project_type', '');
        $mobile = $this->auth->getUserMobile(); // 获取当前用户手机号
        $offset = ($page - 1) * $limit;

        // ===== 查询项目 + 采集人（优先） =====
        $projectQuery = Db::name('project')
            ->alias('p')
            ->join('sw_project_collector c', 'p.id = c.project_id AND c.role_group = "start"', 'LEFT')
            ->where('c.mobile', $mobile);

        if (!empty($projectType)) {
            $projectQuery->whereExists(function ($existsQuery) use ($projectType) {
                $existsQuery->name('category')
                    ->alias('cat')
                    ->whereRaw('(cat.id = p.category_id OR cat.id = p.sub_category_id)')
                    ->whereLike('cat.name', '%' . $projectType . '%');
            });
        }

        if (!empty($keyword)) {
            $projectQuery->where(function($query) use ($keyword) {
                $query->whereLike('p.name', '%' . $keyword . '%')
                    ->whereOr('p.product_name', 'like', '%' . $keyword . '%');
            });
        }

        $projectQuery->field('p.id, p.name, p.category_id, p.sub_category_id, p.product_name, c.role_id');

        $projectCountQuery = clone $projectQuery;

        // 查询当前页数据
        $projectResults = $projectQuery->order('id desc')->limit($offset, $limit)->select();
        $projectCount = count($projectResults);

        // ===== 如果不足 limit，从任务表中补足 =====
        $remaining = $limit - $projectCount;
        $taskResults = [];

        if ($remaining > 0) {
//            $taskResults = Db::name('task')->alias('task')
//                ->join('project project', 'task.project_id = project.id', 'LEFT')
//                ->join('task prev_task', 'task.previous_task_id = prev_task.id', 'INNER')
//                ->where('task.collector_mobile', $mobile)
//                ->where('task.status', 1)
//                ->where('prev_task.status', 2) // 上一个任务必须完成
//                ->field('task.id, task.dispatcher_name, task.dispatcher_role_id, task.dispatch_time,
//                    task.collector_role_id,
//                    project.name as project_name, project.category_id as category_id,
//                    project.sub_category_id as sub_category_id, project.product_name')
//                ->order('id desc')
//                ->limit($remaining)
//                ->select();
            $taskResults = Db::name('task')->alias('task')
                ->join('project project', 'task.project_id = project.id', 'LEFT')
                ->join('sw_task_user tu', 'task.id = tu.task_id', 'INNER')
                ->where('tu.user_mobile', $mobile)
                ->where('tu.status', 0)
                ->where('task.status', 1);

            if (!empty($projectType)) {
                $taskResults->whereExists(function ($existsQuery) use ($projectType) {
                    $existsQuery->name('category')
                        ->alias('cat')
                        ->whereRaw('(cat.id = project.category_id OR cat.id = project.sub_category_id)')
                        ->whereLike('cat.name', '%' . $projectType . '%');
                });
            }

            if (!empty($keyword)) {
                $taskResults->where(function($query) use ($keyword) {
                    $query->whereLike('project.name', '%' . $keyword . '%')
                        ->whereOr('project.product_name', 'like', '%' . $keyword . '%')
                        ->whereOr('task.dispatcher_name', 'like', '%' . $keyword . '%');
                });
            }

            $taskResults->where(function($query) use ($mobile) {
                    // 流转条件：
                    // 1. 第一个任务（type=1）：直接显示
                    $query->where('tu.type', 1)
                        // 2. 后续任务：需要上一个任务已完成
                        ->whereOr(function($subQuery) use ($mobile) {
                            $subQuery->where('tu.type', '>', 1)
                                ->whereExists(function($existsQuery) use ($mobile) {
                                    $existsQuery->name('task')
                                        ->alias('prev_task')
                                        ->join('sw_task_user prev_tu', 'prev_task.id = prev_tu.task_id')
                                        ->whereRaw('prev_task.id = task.previous_task_id')
                                        ->whereRaw('prev_tu.type = tu.type - 1')  // 使用 whereRaw 而不是 on 条件
                                        ->where('prev_task.status', 2);
                                });
                        });
                })
                ->field('task.id, task.dispatcher_name, task.dispatcher_role_id, task.dispatch_time, 
                    task.collector_role_id, task.previous_task_id,
                    project.name as project_name, project.category_id as category_id, 
                    project.sub_category_id as sub_category_id, project.product_name,
                    tu.type, tu.role_id, tu.role_name')
                ->order('task.id desc')
                ->limit($remaining)
                ->select();
        }

        // ===== 统计总条数（用于分页器）=====
        $projectTotal = $projectCountQuery->count(); // 项目总数

        $taskTotalQuery = Db::name('task')
            ->where('collector_mobile', $mobile)
            ->where('status', 1);

        if (!empty($projectType)) {
            $taskTotalQuery->whereExists(function ($existsQuery) use ($projectType) {
                $existsQuery->name('project')
                    ->alias('p')
                    ->join('category cat', '(cat.id = p.category_id OR cat.id = p.sub_category_id)')
                    ->whereRaw('p.id = sw_task.project_id')
                    ->whereLike('cat.name', '%' . $projectType . '%');
            });
        }

        if (!empty($keyword)) {
            $taskTotalQuery->where(function($query) use ($keyword) {
                $query->whereExists(function($existsQuery) use ($keyword) {
                    $existsQuery->name('project')
                        ->alias('p')
                        ->whereRaw('p.id = sw_task.project_id')
                        ->where(function($subQuery) use ($keyword) {
                            $subQuery->whereLike('p.name', '%' . $keyword . '%')
                                ->whereOr('p.product_name', 'like', '%' . $keyword . '%');
                        });
                });
            });
        }

        $taskTotal = $taskTotalQuery->count(); // 任务总数

        $totalCount = $projectTotal + $taskTotal;

        // ===== 标记来源，统一结构 =====
        $data = [];
        $categoryMap = CategoryModel::getMap();
        $roleMap = RoleModel::getMap();

        foreach ($projectResults as $item) {
            $typeName = $categoryMap[$item['category_id']] ?? '';
            $typeName = (!empty($typeName) ? $typeName . '-' : '') . ($categoryMap[$item['sub_category_id']] ?? '');
            $data[] = [
                'type' => 'project',
                'id' => $item['id'],
                'project_type_name' => $typeName,
                'project_name' => $item['name'],
                'project_role' => $roleMap[$item['role_id']] ?? '',
                'product_name' => $item['product_name'],
                'dispatcher_role' => '',//源头，无数据
                'dispatcher_name' => '',//源头，无数据
                'dispatch_time' => '',//源头，无数据
            ];
        }

        foreach ($taskResults as $item) {
            $projectTypeName = $categoryMap[$item['category_id']] ?? '';
            $projectTypeName = (!empty($projectTypeName) ? $projectTypeName . '-' : '') . ($categoryMap[$item['sub_category_id']] ?? '');
            $data[] = [
                'type' => 'task',
                'id' => $item['id'],
                'project_type_name' => $projectTypeName,
                'project_name' => $item['project_name'],
                'project_role' => $roleMap[$item['collector_role_id']] ?? '',
                'product_name' => $item['product_name'],
                'dispatcher_role' => $roleMap[$item['dispatcher_role_id']] ?? '',
                'dispatcher_name' => $item['dispatcher_name'],
                'dispatch_time' => date('Y-m-d H:i:s', $item['dispatch_time']),
            ];
        }


        // ===== 返回 JSON 格式数据 =====
        $this->success('成功', [
            'total' => $totalCount, // 总条数
            'data' => $data
        ]);
    }

    /**
     * 采集数据
     */
    public function collect()
    {
        $params = $this->request->only(['longitude', 'latitude', 'weight', 'type', 'id', 'image']);
        $validate = new \app\api\validate\TaskCollect();

        // 入参验证
        if (!$validate->check($params)) {
            $this->error($validate->getError());
        }

        $mobile = $this->auth->getUserMobile();
        $userId = $this->auth->id;

        try {
            if ($params['type'] == 'project') {
                // 创建任务
                $result = (new TaskCreateService())->createTask($mobile, $userId, $params);
            } else {
                // 任务流转
                $result = (new TaskTransferService())->taskTransfer($mobile, $userId, $params);
            }

            if (!$result) {
                $this->error('采集数据失败');
            }

        } catch (\Exception $e) {
            $this->error($e->getMessage());
        }
        $this->success('采集数据成功', true);
    }

    /**
     * 参与项目
     */
    public function joinProject()
    {
        $userId = $this->auth->id;
        $mobile = $this->auth->mobile;

        $field = [
            'collector.id',
            'collector.project_id',
            'collector.role_id',
            'project.name as project_name',
            'project.product_name',
            'project.category_id',
            'project.sub_category_id',
        ];
        $field = [
            'ANY_VALUE(collector.id)' => 'id',
            'collector.project_id',
            'ANY_VALUE(collector.role_id)' => 'role_id',
            'project.name' => 'project_name',
            'project.product_name',
            'project.category_id',
            'project.sub_category_id',
        ];

        $list = Db::name('project_collector')
            ->alias('collector')
            ->join('project project', 'project.id = collector.project_id')
            ->field($field)
            ->where('collector.mobile', $mobile)
            ->group('collector.project_id')
            ->order('collector.project_id desc')
            ->select();

        if (empty($list)) {
            $this->success('', []);
        }

        $categoryMap = CategoryModel::getMap();
        $roleMap = RoleModel::getMap();

        $result = [];
        foreach ($list as $item) {
            $result[] = [
                'id' => $item['id'],
                'project_id' => $item['project_id'],
                'project_name' => $item['project_name'],
                'project_type' => $categoryMap[$item['category_id']] ?? '',
                'project_subtype' => $categoryMap[$item['sub_category_id']] ?? '',
                'product_name' => $item['product_name'],
                'project_role' => $roleMap[$item['role_id']] ?? '',
            ];
        }

        $this->success('成功', $result);
    }

    /**
     * 项目采集记录
     */
    public function collectRecord()
    {
        $page = $this->request->post('page', 1);
        $limit = $this->request->post('limit', 10);
        $projectId = $this->request->post('project_id');
        $keyword = $this->request->post('keyword', '');
        // 项目类型筛选（一级分类名称，模糊匹配）
        $projectType = $this->request->post('project_type', '');
        if (!$projectId) {
            $this->error('请选择项目');
        }
        $userId = $this->auth->id;
        $list = TaskRecordModel::alias('record')
            ->with(['task'])
            ->where('record.project_id', $projectId)
            ->where('record.user_id', $userId);

        if (!empty($projectType)) {
            $list->where(function ($query) use ($projectType) {
                $query->whereLike('record.project_type', '%' . $projectType . '%')
                    ->whereOr('record.project_subtype', 'like', '%' . $projectType . '%');
            });
        }

        if (!empty($keyword)) {
            $list->where(function($query) use ($keyword) {
                $query->whereLike('record.project_name', '%' . $keyword . '%')
                    ->whereOr('record.product_name', 'like', '%' . $keyword . '%')
                    ->whereOr('record.project_type', 'like', '%' . $keyword . '%')
                    ->whereOr('record.project_subtype', 'like', '%' . $keyword . '%');
            });
        }

        $list = $list->field('record.id, record.task_id, record.project_id, record.project_type, 
            record.project_subtype, record.project_name, record.product_name, record.createtime')
            ->order('record.createtime desc')
            ->paginate($limit, false, ['page' => $page]);

        if (!$list) {
            $this->success('没有数据', []);
        }

        $roleMap = RoleModel::getMap();

        $list->each(function ($item) use ($roleMap) {
            $task = $item->task;

            // 安全判断：确保 $task 是对象再访问其属性
            if (is_object($task)) {
                $item->collector_role = $roleMap[$task->collector_role_id] ?? '';
                $item->collector_name = $task->collector_name ?? '';
                $item->collection_address = $task->collection_address ?? '';
                $item->weight = $task->weight ?? 0;
            } else {
                // 如果没有 task，设置默认值
                $item->collector_role = '';
                $item->collector_name = '';
                $item->collection_address = '';
                $item->weight = 0;
            }

            // 清理字段
            unset($item['task']);
            $item->createtime = date('Y-m-d', $item->createtime);
            return $item;
        });

        $this->success('获取成功', $list);
    }
}