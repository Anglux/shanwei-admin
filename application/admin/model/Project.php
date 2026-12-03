<?php

namespace app\admin\model;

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

    // 追加属性
    protected $append = [
        'type_text',
        'start_time_text',
        'status_text'
    ];


    public function getTypeList()
    {
        return [' 1' => __('Type  1'), ' 2' => __('Type  2'), ' 3' => __('Type  3')];
    }

    public function getStatusList()
    {
        return ['normal' => __('Normal'), 'hidden' => __('Hidden')];
    }


    public function getTypeTextAttr($value, $data)
    {
        $value = $value ?: ($data['type'] ?? '');
        $list = $this->getTypeList();
        return $list[$value] ?? '';
    }


    public function getStartTimeTextAttr($value, $data)
    {
        $value = $value ?: ($data['start_time'] ?? '');
        return is_numeric($value) ? date("Y-m-d H:i:s", $value) : $value;
    }


    public function getStatusTextAttr($value, $data)
    {
        $value = $value ?: ($data['status'] ?? '');
        $list = $this->getStatusList();
        return $list[$value] ?? '';
    }

    protected function setStartTimeAttr($value)
    {
        return $value === '' ? null : ($value && !is_numeric($value) ? strtotime($value) : $value);
    }


    public function collector()
    {
        return $this->belongsTo('ProjectCollector', 'project_id', 'id', [], 'LEFT')->setEagerlyType(0);
    }

    public function category()
    {
        return $this->belongsTo('Category', 'category_id', 'id', [], 'LEFT')->setEagerlyType(0);
    }

    public function subcategory()
    {
        return $this->belongsTo('Category', 'sub_category_id', 'id', [], 'LEFT')->setEagerlyType(0);
    }

    public function getCategoryMap($ids)
    {
        if (!$ids) {
            return [];
        }
        $categoryList = $this->whereIn('id', $ids)
            ->field('id, category_id, sub_category_id')
            ->select();
        if (!$categoryList) {
            return [];
        }

        $categoryIds = [];
        foreach ($categoryList as $item) {
            $categoryIds[] = $item['category_id'];
            $categoryIds[] = $item['sub_category_id'];
        }
        $categoryIds = array_unique($categoryIds);

        // 查分类数据
        $categories = [];
        if ($categoryIds) {
            $categories = Category::whereIn('id', $categoryIds)->column('name', 'id');
        }

        $map = [];
        foreach ($categoryList as $item) {
            $map[$item['id']] = [
                'category_name' => $categories[$item['category_id']] ?? '',
                'sub_category_name' => $categories[$item['sub_category_id']] ?? '',
            ];
        }

        return $map;
    }
}
