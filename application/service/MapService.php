<?php

namespace app\service;

use think\Db;

class MapService
{

    // 定义所有省份常量
    const ALL_PROVINCES = [
        "北京", "天津", "河北", "山西", "内蒙古", "辽宁", "吉林", "黑龙江",
        "上海", "江苏", "浙江", "安徽", "福建", "江西", "山东", "河南",
        "湖北", "湖南", "重庆", "四川", "贵州", "云南", "西藏", "陕西",
        "甘肃", "青海", "宁夏", "新疆", "广东", "广西", "海南", "台湾"
    ];

    /**
     * 高效统计省份采集次数和TOP5项目
     */
    public static function getProvinceStatsBest($params)
    {
        try {
            // 使用关联数组提高查找效率
            $provinceStatsMap = [];
            $tooltipDataMap = [];

            foreach (self::ALL_PROVINCES as $province) {
                $provinceStatsMap[$province] = ['name' => $province, 'value' => 0];
                $tooltipDataMap[$province] = ['name' => $province, 'value' => []];
            }

            // 定义条件映射
            $taskConditions = [
                'province_code' => ['province_code', '=', 'string'],
                'role_id' => ['collector_role_id', '=', 'int'],
            ];

            $projectConditions = [
                'category_id' => ['p.category_id', '=', 'int'],
                'sub_category_id' => ['p.sub_category_id', '=', 'int'],
            ];

            // 第一步：获取所有省份的采集统计
            $provinceQuery = Db::name('task')
                ->where([
                    ['status', '=', 2],
                    ['province', '<>', '']
                ])
                ->field('province as name, COUNT(*) as value')
                ->group('province');
//                ->select();

            // 添加task表条件
            foreach ($taskConditions as $param => $condition) {
                if (isset($params[$param]) && $params[$param] !== '') {
                    $value = $condition[2] === 'int' ? intval($params[$param]) : $params[$param];
                    $provinceQuery->where($condition[0], $condition[1], $value);
                }
            }

            // 时间范围条件
            if (!empty($params['start_time']) && !empty($params['end_time'])) {
                $provinceQuery->whereBetween('createtime', [
                    intval($params['start_time']),
                    intval($params['end_time'])
                ]);
            }

            // 添加项目相关条件
            $needProjectJoin = false;
            foreach ($projectConditions as $param => $condition) {
                if (isset($params[$param]) && $params[$param]) {
                    $needProjectJoin = true;
                    break;
                }
            }

            if ($needProjectJoin) {
                $provinceQuery->alias('t')
                    ->join('sw_project p', 't.project_id = p.id');

                foreach ($projectConditions as $param => $condition) {
                    if (isset($params[$param]) && $params[$param]) {
                        $value = $condition[2] === 'int' ? intval($params[$param]) : $params[$param];
                        $provinceQuery->where($condition[0], $condition[1], $value);
                    }
                }
            }

            // 权限控制：非超管只能查看自己关联的项目
            if (!empty($params['admin_id'])) {
                $provinceQuery->join('admin_project ap', 't.project_id = ap.project_id and ap.admin_id = ' . intval($params['admin_id']));
            }

            $actualProvinceStats = $provinceQuery->select();

            // 更新省份统计值
            foreach ($actualProvinceStats as $actualStat) {
                $provinceName = mb_substr($actualStat['name'], 0, 2);
                if (isset($provinceStatsMap[$provinceName])) {
                    $provinceStatsMap[$provinceName]['value'] = $actualStat['value'];
                }
            }

            // 第二步：批量获取所有项目的排名数据
            $projectQuery = Db::name('task')
                ->alias('t')
                ->join('sw_project p', 't.project_id = p.id')
                ->where([
                    ['t.status', '=', 2],
                    ['t.province', '<>', ''],
                    ['p.name', '<>', '']
                ])
                ->field('t.province, p.name as project_name, COUNT(*) as project_count')
                ->group('t.province, t.project_id, p.name')
                ->order('t.province, project_count DESC');
//                ->select();
            // 添加task表条件
            foreach ($taskConditions as $param => $condition) {
                if (isset($params[$param]) && $params[$param] !== '') {
                    $value = $condition[2] === 'int' ? intval($params[$param]) : $params[$param];
                    $projectQuery->where('t.' . $condition[0], $condition[1], $value);
                }
            }

            // 时间范围条件
            if (!empty($params['start_time']) && !empty($params['end_time'])) {
                $projectQuery->whereBetween('t.createtime', [
                    intval($params['start_time']),
                    intval($params['end_time'])
                ]);
            }

            // 添加项目表条件
            foreach ($projectConditions as $param => $condition) {
                if (isset($params[$param]) && $params[$param]) {
                    $value = $condition[2] === 'int' ? intval($params[$param]) : $params[$param];
                    $projectQuery->where($condition[0], $condition[1], $value);
                }
            }

            // 权限控制：非超管只能查看自己关联的项目
            if (!empty($params['admin_id'])) {
                $projectQuery->join('admin_project ap', 't.project_id = ap.project_id and ap.admin_id = ' . intval($params['admin_id']));
            }

            $allProjects = $projectQuery->select();

            // 使用数组分组提高效率
            $groupedProjects = [];
            foreach ($allProjects as $project) {
                $province = mb_substr($project['province'], 0, 2);
                if (!isset($groupedProjects[$province])) {
                    $groupedProjects[$province] = [];
                }
                $groupedProjects[$province][] = [
                    'name' => $project['project_name'],
                    'value' => $project['project_count']
                ];
            }

            // 处理每个省份的TOP5项目
            foreach ($groupedProjects as $province => $projects) {
                if (isset($tooltipDataMap[$province])) {
                    $tooltipDataMap[$province]['value'] = array_slice($projects, 0, 5);
                }
            }

            return [
                'data' => array_values($provinceStatsMap),
                'toolTipData' => array_values($tooltipDataMap)
            ];

        } catch (\Exception $e) {
            \think\Log::error('统计省份采集次数和TOP5项目方法失败: ' . $e->getMessage());

            // 返回默认数据
            $defaultData = [];
            $defaultTooltip = [];

            foreach (self::ALL_PROVINCES as $province) {
                $defaultData[] = ['name' => $province, 'value' => 0];
                $defaultTooltip[] = ['name' => $province, 'value' => []];
            }

            return [
                'data' => $defaultData,
                'toolTipData' => $defaultTooltip
            ];
        }
    }
}