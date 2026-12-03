<?php

namespace app\api\validate;

use think\Validate;

class TaskCollect extends Validate
{
    /**
     * 验证规则
     */
    protected $rule = [
//        'collection_address' => 'require',
        'longitude' => 'require',
        'latitude' => 'require',
        'weight' => 'require',
        'type' => 'require|in:project,task',
        'id' => 'require',
        'image' => 'require',
    ];
    /**
     * 提示消息
     */
    protected $message = [
//        'collection_address.require' => '采集地址不能为空',
        'longitude.require' => '经度不能为空',
        'latitude.require' => '纬度不能为空',
        'weight.require' => '请填写重量',
        'type.require' => '请选择采集类型',
        'type.in' => '不支持的采集类型',
        'id.require' => '请选择要采集的数据',
        'image.require' => '请上传图片',
    ];
}