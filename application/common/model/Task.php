<?php

namespace app\common\model;

use think\Model;

class Task extends Model
{
    // 表名
    protected $name = 'task';

    // 自动写入时间戳字段
    protected $autoWriteTimestamp = 'integer';

    // 定义时间戳字段名
    protected $createTime = 'createtime';
    protected $updateTime = 'updatetime';
    protected $deleteTime = false;

    public function toolchain_vid()
    {
        return $this->hasOne('ToolchainVid', 'task_id', 'id');
    }
}