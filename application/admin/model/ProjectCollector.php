<?php

namespace app\admin\model;

use think\Model;

class ProjectCollector extends Model
{


    // 表名
    protected $name = 'project_collector';

    // 自动写入时间戳字段
    protected $autoWriteTimestamp = 'integer';

    // 定义时间戳字段名
    protected $createTime = 'createtime';
    protected $updateTime = 'updatetime';
    protected $deleteTime = false;


    public function saveAllProjectCollector($projectId, $collector)
    {
        // 删除原有数据
        $this->where('project_id', $projectId)->delete();

        $sort = 1;
        $insertData = [];

        // 定义角色分组
        $roleGroups = ['start', 'process', 'end'];

        foreach ($roleGroups as $group) {
            // 检查该角色类型是否有有效数据
            if (!empty($collector[$group]['role_id']) && !empty($collector[$group]['project_collector'])) {
                foreach ($collector[$group]['project_collector'] as $item) {
                    // 确保姓名不为空
                    if (!empty($item['name'])) {
                        $insertData[] = [
                            'project_id' => $projectId,
                            'role_id' => $collector[$group]['role_id'],
                            'role_group' => $group,
                            'name' => $item['name'],
                            'mobile' => $item['mobile'] ?? '',
                            'sort' => $sort++,
                            'createtime' => time(),
                            'updatetime' => time(),
                        ];
                    }
                }
            }
        }

        try {
            if (!empty($insertData)) {
                $result = $this->saveAll($insertData);
                if (!$result) {
                    return false;
                }
            }
            return true;
        } catch (\Exception $e) {
            return false;
        }

    }

    /**
     * 根据role_group还原采集人员数据（推荐方案）
     * @param int $projectId 项目ID
     * @return array
     */
    public function getAllProjectCollector($projectId)
    {
        // 获取项目所有采集人员，按role_group和sort排序
        $list = $this->where('project_id', $projectId)
            ->order('role_group', 'asc')
            ->order('sort', 'asc')
            ->select();

        // 初始化返回数据
        $result = [
            'start' => [
                'role_id' => '',
                'project_collector' => '[]'  // 空的JSON数组
            ],
            'process' => [
                'role_id' => '',
                'project_collector' => '[]'  // 空的JSON数组
            ],
            'end' => [
                'role_id' => '',
                'project_collector' => '[]'  // 空的JSON数组
            ]
        ];

        if (empty($list)) {
            return $result;
        }

        // 按role_group分组
        $groupedData = [];
        foreach ($list as $item) {
            $group = $item['role_group'];
            if (!isset($groupedData[$group])) {
                $groupedData[$group] = [
                    'role_id' => $item['role_id'],
                    'project_collector' => []
                ];
            }

            $groupedData[$group]['project_collector'][] = [
                'name' => $item['name'],
                'mobile' => $item['mobile']
            ];
        }

//        // 合并到结果中
//        foreach ($groupedData as $group => $data) {
//            if (isset($result[$group])) {
//                $result[$group] = $data;
//            }
//        }
        // 合并到结果中，并将数组转为JSON
        foreach ($groupedData as $group => $data) {
            if (isset($result[$group])) {
                $result[$group]['role_id'] = $data['role_id'];
                $result[$group]['project_collector'] = json_encode($data['project_collector'], JSON_UNESCAPED_UNICODE);
            }
        }

        return $result;
    }
}