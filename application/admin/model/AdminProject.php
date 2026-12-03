<?php

namespace app\admin\model;

use think\Model;


class AdminProject extends Model
{


    // 表名
    protected $name = 'admin_project';

    // 自动写入时间戳字段
    protected $autoWriteTimestamp = 'integer';

    // 定义时间戳字段名
    protected $createTime = 'createtime';
    protected $updateTime = false;
    protected $deleteTime = false;

    // 追加属性
    protected $append = [

    ];


    public function getAdminProjectMap($adminIds)
    {
        $list = $this->alias('a')
            ->join('project project', 'a.project_id = project.id', 'LEFT')
            ->whereIn('a.admin_id', $adminIds)
            ->field('a.admin_id, a.project_id, project.name as project_name')
            ->select();
        if (!$list) {
            return [];
        }
        // 将结果转成map,admin_id为key,project_name为value,project_name用逗号分隔
        $result = [];
        foreach ($list as $item) {
            $adminId = $item['admin_id'];
            $projectName = $item['project_name'] ?? '';
            if (!$projectName) {
                continue;
            }

            if (!isset($result[$adminId])) {
                $result[$adminId] = [];
            }
            $result[$adminId][] = $projectName;
        }

        // 将每个 admin_id 对应的项目名称用逗号拼接
        foreach ($result as $adminId => $projectNames) {
            $result[$adminId] = implode('，', $projectNames);
        }
        return $result;
    }


}
