<?php

namespace app\admin\model;

use think\Model;


class Role extends Model
{


    // 表名
    protected $name = 'role';

    // 自动写入时间戳字段
    protected $autoWriteTimestamp = 'integer';

    // 定义时间戳字段名
    protected $createTime = 'createtime';
    protected $updateTime = 'updatetime';
    protected $deleteTime = false;

    // 追加属性
    protected $append = [

    ];


    public function getTypeList()
    {
        //initiator=发起方,processor=处理方,finalizer=终结方
        return ['initiator' => __('发起方'), 'processor' => __('处理方'), 'finalizer' => __('终结方')];
    }

    public function getTypeName($type)
    {
        return $this->getTypeList()[$type] ?? '';
    }

    public function checkAllType($ids)
    {
        $types = $this->whereIn('id', $ids)->where('type', '<>', 'processor')->column('type');
        $typeList = $this->getTypeList();
        unset($typeList['processor']);
        return count($types) == count($typeList);
    }

    public function getListByIds($ids)
    {
        return $this->whereIn('id', $ids)->select();
    }

    public function getTypeMapByIds($ids)
    {
        return $this->whereIn('id', $ids)->column('type', 'id');
    }
}
