<?php

namespace app\common\model;

use think\Model;

class ToolchainVid extends Model
{
    // 表名
    protected $name = 'toolchain_vid';

    // 自动写入时间戳字段
    protected $autoWriteTimestamp = 'integer';

    // 定义时间戳字段名
    protected $createTime = 'createtime';
    protected $updateTime = 'updatetime';

}