<?php

namespace app\common\model;

use think\Model;
use traits\model\SoftDelete;

class Project extends Model
{

    use SoftDelete;

    

    // 表名
    protected $name = 'project';
    
    // 自动写入时间戳字段
    protected $autoWriteTimestamp = 'integer';

    // 定义时间戳字段名
    protected $createTime = 'createtime';
    protected $updateTime = 'updatetime';
    protected $deleteTime = 'deletetime';

    public static function getTypeName($type){
        $list = self::getTypeList();
        return $list[$type] ?? '';
    }

    public static function getTypeList()
    {
        return [
            '1' => '低值回收',
            '2' => '高值回收产品',
            '3' => '其他种类'
        ];
    }
}
