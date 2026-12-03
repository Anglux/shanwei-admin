<?php

namespace app\common\model;

use think\Model;

class TaskRecord extends Model
{
    // 表名
    protected $name = 'task_record';

    // 自动写入时间戳字段
    protected $autoWriteTimestamp = 'integer';

    // 定义时间戳字段名
    protected $createTime = 'createtime';
    protected $updateTime = 'updatetime';
    protected $deleteTime = false;

    public function task()
    {
        return $this->belongsTo('Task', 'task_id', 'id');
    }
}