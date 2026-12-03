<?php

namespace app\common\model;

use think\Model;

class TaskStatistics extends Model
{
    // 表名
    protected $name = 'task_statistics';

    // 自动写入时间戳字段
    protected $autoWriteTimestamp = 'integer';

    // 定义时间戳字段名
    protected $createTime = 'createtime';
    protected $updateTime = 'updatetime';
    protected $deleteTime = false;
}