<?php

namespace app\admin\controller;

use app\common\controller\Backend;
use think\Db;

/**
 * 区块链上链记录管理
 *
 * @icon fa fa-circle-o
 */
class BlockchainRecord extends Backend
{

    /**
     * BlockchainRecord模型对象
     * @var \app\admin\model\BlockchainRecord
     */
    protected $model = null;

    public function _initialize()
    {
        parent::_initialize();
        $this->model = new \app\admin\model\Task();
//        $this->view->assign("statusList", $this->model->getStatusList());

        $categoryModel = new \app\admin\model\Category();
        $categoryList = $categoryModel->getParentMap();
        $subCategoryList = $categoryModel->getSubMap();
        $this->view->assign("categoryList", $categoryList);
        $this->assignconfig("categoryList", $categoryList);
        $this->view->assign("subCategoryList", $subCategoryList);
        $this->assignconfig("subCategoryList", $subCategoryList);
    }


    /**
     * 列表：一级项目类型、二级项目类型、项目名称、项目背景、启动时间、项目地址、图片、视频、关键事件、区块链认证证书。
     */
    public function index()
    {
        // 启用关联查询
        $this->relationSearch = true;

        // 设置过滤方法
        $this->request->filter(['strip_tags', 'trim']);

        if (false === $this->request->isAjax()) {
            return $this->view->fetch();
        }

        // 如果是 Selectpage 请求，转发
        if ($this->request->request('keyField')) {
            return $this->selectpage();
        }

        // 构建搜索参数（where, sort, order, offset, limit）
        [$where, $sort, $order, $offset, $limit] = $this->buildparams();

        // 构建主查询：关联 project 和 vid 表，且 vid.task_id != 0
        $model = Db::name('task')
            ->alias('task')
            ->join('sw_project project', 'task.project_id = project.id', 'INNER')
            ->join('sw_toolchain_vid vid', 'vid.task_id = task.id AND vid.task_id != 0', 'INNER'); // 确保 task_id 有值且不为0
//            ->join('sw_category category', 'project.category_id = category.id', 'LEFT')  // 一级分类
//            ->join('sw_category sub_category', 'project.sub_category_id = sub_category.id', 'LEFT'); // 二级分类

        // 应用搜索条件（relationSearch 会自动处理 t.xxx、p.xxx、v.xxx 等前缀字段）
        $list = $model
            ->where($where)
            ->field([
                'task.id',
                'project.category_id',
//                'category.name' => 'category_name',         // 一级分类名称
                'project.sub_category_id',
//                'sub_category.name' => 'sub_category_name',     // 二级分类名称
                'project.name' => 'project_name',
                'project.intro',
                'project.start_time',
                'project.address',
                'project.image',
                'project.file',
                'project.events',
                'vid.tx_id'
            ])
            ->order($sort, $order)
            ->paginate($limit);

        $items = $list->items(); // 返回数组

        $processedItems = array_map(function ($item) {
            return [
                'id' => $item['id'],
                'project' => [
                    'category_id' => $item['category_id'],
//                    'category_name'  => $item['category_name'],
                    'sub_category_id' => $item['sub_category_id'],
//                    'sub_category_name' => $item['sub_category_name'],
                    'name' => $item['project_name'],
                    'intro' => strip_tags($item['intro']),
                    'start_time' => $item['start_time'],
                    'address' => strip_tags($item['address']),
                    'image' => $item['image'],
                    'file' => $item['file'],
                    'events' => strip_tags($item['events'])
                ],
                'vid' => [
                    'tx_id' => $item['tx_id']
                ]
            ];
        }, $items);

        // 返回 JSON 数据
        $result = [
            'total' => $list->total(),
            'rows' => $processedItems
        ];

        return json($result);
    }


    public function detail($ids = null)
    {
        $row = $this->model->get($ids);
        if (!$row) {
            $this->error(__('No Results were found'));
        }

        // 获取项目
        $project = Db::name('project')->where('id', $row['project_id'])->find();
        $project['category_name'] = Db::name('category')->where('id', $project['category_id'])->value('name');
        $project['sub_category_name'] = Db::name('category')->where('id', $project['sub_category_id'])->value('name');

        // 获取vid
        $toolChain = Db::name('toolchain_vid')->where('task_id', $ids)->find();

        $this->view->assign('row', $row);
        $this->view->assign('project', $project);
        $this->view->assign('toolChain', $toolChain);
        return $this->view->fetch();
    }
}
