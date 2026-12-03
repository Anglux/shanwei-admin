<?php

namespace app\admin\model;

use think\Model;

class TaskLog extends Model
{

    // 表名
    protected $name = 'task_log';

    // 自动写入时间戳字段
    protected $autoWriteTimestamp = 'integer';

    // 定义时间戳字段名
    protected $createTime = 'createtime';
    protected $updateTime = false;
}