<?php

namespace app\admin\model;

use think\Model;
use traits\model\SoftDelete;


class Task extends Model
{

    use SoftDelete;

    // 表名
    protected $name = 'task';

    // 自动写入时间戳字段
    protected $autoWriteTimestamp = 'integer';

    // 定义时间戳字段名
    protected $createTime = 'createtime';
    protected $updateTime = 'updatetime';
    protected $deleteTime = 'deletetime';

    // 追加属性
    protected $append = [
        'status_text',
        'type_text',
        'dispatch_time_text'
    ];

    protected static function init()
    {
        self::afterWrite(function ($row) {
            $pk = $row->getPk();
            $row->getQuery()->where($pk, $row[$pk])->setInc('update_count');
        });
    }

    public function getStatusList()
    {
        return ['0' => __('Status  0'), '1' => __('Status  1'), '2' => __('Status  2')];
    }

    public function getTypeList()
    {
        return ['1' => __('Type  1'), '2' => __('Type  2'), '3' => __('Type  3')];
    }


    public function getStatusTextAttr($value, $data)
    {
        $value = $value ?: ($data['status'] ?? '');
        $list = $this->getStatusList();
        return $list[$value] ?? '';
    }


    public function getTypeTextAttr($value, $data)
    {
        $value = $value ?: ($data['type'] ?? '');
        $list = $this->getTypeList();
        return $list[$value] ?? '';
    }


    public function getDispatchTimeTextAttr($value, $data)
    {
        $value = $value ?: ($data['dispatch_time'] ?? '');
        return is_numeric($value) ? date("Y-m-d H:i:s", $value) : $value;
    }

    protected function setDispatchTimeAttr($value)
    {
        return $value === '' ? null : ($value && !is_numeric($value) ? strtotime($value) : $value);
    }


    public function project()
    {
        return $this->belongsTo('Project', 'project_id', 'id', [], 'LEFT')->setEagerlyType(0);
    }

}
