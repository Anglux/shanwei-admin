<?php

namespace app\admin\model;

use think\Model;


class BlockchainRecord extends Model
{


    // 表名
    protected $name = 'blockchain_record';

    // 自动写入时间戳字段
    protected $autoWriteTimestamp = 'integer';

    // 定义时间戳字段名
    protected $createTime = 'createtime';
    protected $updateTime = false;
    protected $deleteTime = false;

    // 追加属性
    protected $append = [
        'on_chain_time_text',
        'block_time_text',
        'status_text'
    ];


    public function getStatusList()
    {
        return ['pending' => __('待处理'), 'success' => __('成功'), 'failed' => __('失败')];
    }


    public function getOnChainTimeTextAttr($value, $data)
    {
        $value = $value ?: ($data['on_chain_time'] ?? '');
        return is_numeric($value) ? date("Y-m-d H:i:s", $value) : $value;
    }


    public function getBlockTimeTextAttr($value, $data)
    {
        $value = $value ?: ($data['block_time'] ?? '');
        return is_numeric($value) ? date("Y-m-d H:i:s", $value) : $value;
    }


    public function getStatusTextAttr($value, $data)
    {
        $value = $value ?: ($data['status'] ?? '');
        $list = $this->getStatusList();
        return $list[$value] ?? '';
    }

    protected function setOnChainTimeAttr($value)
    {
        return $value === '' ? null : ($value && !is_numeric($value) ? strtotime($value) : $value);
    }

    protected function setBlockTimeAttr($value)
    {
        return $value === '' ? null : ($value && !is_numeric($value) ? strtotime($value) : $value);
    }


    public function project()
    {
        return $this->belongsTo('Project', 'project_id', 'id', [], 'LEFT')->setEagerlyType(0);
    }
}
