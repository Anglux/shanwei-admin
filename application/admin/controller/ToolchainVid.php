<?php

namespace app\admin\controller;

use app\common\controller\Backend;
use app\service\ChainImageService;
use think\Response;

class ToolchainVid extends Backend
{
    protected $noNeedRight = ['*'];

    public function downloadChain()
    {
        $taskId = $this->request->get('task_id');

        // 查询：一级分类，二级分类，项目名称，上链时间，编号

        $chain = \app\common\model\ToolchainVid::where('task_id', $taskId)
            ->field('id, task_id, vid, tx_id, chain_time')
            ->find();
        if (!$chain) {
            $this->error('上链数据不存在');
        }

        // 通过task_id 查询任务的项目信息
        $task = \app\common\model\Task::alias('task')
            ->join('project project', 'project.id = task.project_id')
            ->where('task.id', $chain->task_id)
            ->field('project.name as project_name, project.category_id, project.sub_category_id')
            ->find();
        if (!$task) {
            $this->error('任务信息不存在');
        }

        // 查询分类名称
        $category = \app\common\model\Category::where('id', $task->category_id)
            ->whereOr('id', $task->sub_category_id)
            ->column('name', 'id');

        // 项目名称，一级分类名称，二级分类名称
        $prjectName = $task->project_name;
        $categoryName = $category[$task->category_id] ?? '';
        $subCategoryName = $category[$task->sub_category_id] ?? '';
        // 上链时间
        $chainTime = !empty($chain->chain_time) ? datetime($chain->chain_time, 'Y-m-d H:i:s') : '';
        // 上链编号
        $txId = $chain->tx_id;
        $vid = $chain->vid;

        $service = new ChainImageService();
        $result = $service->createImage([
            'category_name' => $categoryName,
            'sub_category_name' => $subCategoryName,
            'project_name' => $prjectName,
            'chain_time' => $chainTime,
            'tx_id' => $txId,
            'vid' => $vid
        ]);

        if ($result['code'] != 1) {
            $this->error('图片生成失败');
        }

        // 返回文件下载
        $imageUrl = $result['data']['url']; // 图片实际地址
        $filename = '区块链证书_' . $result['data']['filename']; // 下载时的文件名

        return $this->success('获取成功', null, [
            'url' => $imageUrl,
            'filename' => $filename
        ]);
    }
}