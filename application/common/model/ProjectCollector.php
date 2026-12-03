<?php

namespace app\common\model;

use think\Model;

class ProjectCollector extends Model
{
    // 表名
    protected $name = 'project_collector';

    // 自动写入时间戳字段
    protected $autoWriteTimestamp = 'integer';

    // 定义时间戳字段名
    protected $createTime = 'createtime';
    protected $updateTime = 'updatetime';
    protected $deleteTime = false;

    public function getNameByMobile($mobile)
    {
        return $this->where('mobile', $mobile)->order('id desc')->value('name');
    }

    public function getMobileRoleMap($mobileList)
    {
        // 去除空值
        $mobileList = array_filter($mobileList);
        if (empty($mobileList)) {
            return [];
        }

        $list = $this->alias('pc')
            ->join('role role', 'pc.role_id = role.id', 'left')
            ->join('project project', 'pc.project_id = project.id')
            ->whereIn('mobile', $mobileList)
            ->whereNull('project.deletetime')
            ->field('pc.mobile, pc.role_id, role.name')
            ->select();

        $map = [];
        foreach ($list as $item) {
            $map[$item['mobile']][] = $item['name'];
        }

        // 去除每个手机号对应的重复角色名称
        foreach ($map as $mobile => $roles) {
            $map[$mobile] = array_values(array_unique($roles));
        }

        return $map;
    }
}