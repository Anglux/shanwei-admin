<?php

namespace app\admin\validate;

use think\Validate;

class Project extends Validate
{
    /**
     * 验证规则
     */
    protected $rule = [
        'category_id' => 'require',
        'sub_category_id' => 'require',
    ];
    /**
     * 提示消息
     */
    protected $message = [
        'category_id.require' => '请选择一级项目类型',
        'sub_category_id.require' => '请选择二级项目类型',
    ];
    /**
     * 验证场景
     */
    protected $scene = [
        'add' => ['category_id', 'sub_category_id'],
        'edit' => ['category_id', 'sub_category_id'],
    ];

}
