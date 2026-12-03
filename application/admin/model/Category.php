<?php

namespace app\admin\model;

use think\Model;

class Category extends Model
{
    // 自动写入时间戳字段
    protected $autoWriteTimestamp = 'integer';

    // 定义时间戳字段名
    protected $createTime = 'createtime';
    protected $updateTime = 'updatetime';

    public function getParentList()
    {
        return Category::where('pid', 0)->where('status', 'normal')->field('id, name')->select();
    }

    public function getParentMap()
    {
        return Category::where('pid', 0)->where('status', 'normal')->column('name', 'id');
    }

    public function getSubList($pid = 0)
    {
        return Category::where('pid', '>', 0)
            ->where(function ($query) use ($pid) {
                if ($pid) {
                    $query->where('pid', $pid);
                }
            })
            ->where('status', 'normal')->field('id, name')->select();
    }

    public function getSubMap($pid = 0)
    {
        return Category::where('pid', '>', 0)
            ->where(function ($query) use ($pid) {
                if ($pid) {
                    $query->where('pid', $pid);
                }
            })
            ->where('status', 'normal')->column('name', 'id');
    }


}