<?php

namespace app\service\dashboard_v2;

use think\Db;

class MapV2Service
{
    const ALL_PROVINCES = [
        "北京市", "天津市", "河北省", "山西省", "内蒙古自治区", "辽宁省", "吉林省", "黑龙江省",
        "上海市", "江苏省", "浙江省", "安徽省", "福建省", "江西省", "山东省", "河南省",
        "湖北省", "湖南省", "重庆市", "四川省", "贵州省", "云南省", "西藏自治区", "陕西省",
        "甘肃省", "青海省", "宁夏回族自治区", "新疆维吾尔自治区", "广东省", "广西壮族自治区", "海南省", "台湾省",
        "澳门特别行政区", "香港特别行政区"
    ];

    /**
     * 使用统计表优化省份数据查询，返回全国数据和市数据
     * 根据用户需求：
     * 1. 不传province_code参数时：返回全国数据（包含name、value、level和cityCode）
     * 2. 传province_code参数时：返回空的fullMapData和该省的市数据（只包含name和value）
     */
    public static function getProvinceStatsBest($params)
    {
        try {
            // 初始化结果数组
            $provinceStatsMap = [];
            $cityData = [];

            // 初始化所有省份的数据结构
            foreach (self::ALL_PROVINCES as $province) {
                $provinceStatsMap[$province] = ['name' => $province, 'value' => 0, 'level' => 'province'];
            }

            // 查询省份项目数量统计
            $projectCountQuery = Db::name('task')->alias('task')
                ->whereNotNull('task.province_code')
                ->where('task.status', 2) // 状态: 0=未开始, 1=待采集, 2=已采集
                ->field('task.province_code, COUNT(*) as total_count')
                ->group('task.province_code');

            // 权限控制：非超管只能查看自己关联的项目
            if (!empty($params['admin_id'])) {
                $projectCountQuery->join('admin_project ap', 'task.project_id = ap.project_id')
                      ->where('ap.admin_id', intval($params['admin_id']));
            }

            // 添加查询条件
            if (!empty($params['category_id'])) {
                $projectCountQuery->where('task.category_id', intval($params['category_id']));
            }

            if (!empty($params['sub_category_id'])) {
                $projectCountQuery->where('task.sub_category_id', intval($params['sub_category_id']));
            }

            if (!empty($params['start_time']) && !empty($params['end_time'])) {
                $projectCountQuery->whereBetween('task.collection_time', [
                    intval($params['start_time']),
                    intval($params['end_time'])
                ]);
            }

            // 支持按角色ID筛选（使用FIND_IN_SET）
            if (!empty($params['role_id'])) {
                $projectCountQuery->where('task.collector_role_id', $params['role_id']);
            }

            $provinceProjectCounts = $projectCountQuery->select();

            // 更新每个省份的总项目数量
            foreach ($provinceProjectCounts as $countData) {
                $formattedCode = $countData['province_code'];
                $provinceName = self::codeToProvince($formattedCode);
                if (!$provinceName) continue;

                if (isset($provinceStatsMap[$provinceName])) {
                    $provinceStatsMap[$provinceName]['value'] = $countData['total_count'];
                    $provinceStatsMap[$provinceName]['cityCode'] = $formattedCode; // 添加6位数城市代码
                }
            }

            // 获取市数据（如果指定了省份）
            if (!empty($params['province_code'])) {
                $provinceCode = $params['province_code'];
                $provinceName = self::codeToProvince($provinceCode);
                // 定义直辖市的省份代码
                $municipalities = ['110000', '120000', '310000', '500000']; // 北京、天津、上海、重庆

                // 判断是否为直辖市
                $isMunicipality = in_array($provinceCode, $municipalities);

                // 根据是否为直辖市选择不同的字段
                $fieldToUse = $isMunicipality ? 'region' : 'city';

                $cityQuery = Db::name('task')->alias('task')
                    ->where('task.province_code', $provinceCode)
                    ->where('task.status', 2) // 状态: 0=未开始, 1=待采集, 2=已采集
                    ->field($fieldToUse . ', COUNT(*) as value')
                    ->group($fieldToUse);

                // 权限控制：非超管只能查看自己关联的项目
                if (!empty($params['admin_id'])) {
                    $cityQuery->join('admin_project ap', 'task.project_id = ap.project_id')
                          ->where('ap.admin_id', intval($params['admin_id']));
                }

                // 添加相同的查询条件
                if (!empty($params['category_id'])) {
                    $cityQuery->where('task.category_id', intval($params['category_id']));
                }

                if (!empty($params['sub_category_id'])) {
                    $cityQuery->where('task.sub_category_id', intval($params['sub_category_id']));
                }

                if (!empty($params['start_time']) && !empty($params['end_time'])) {
                    $cityQuery->whereBetween('task.collection_time', [
                        intval($params['start_time']),
                        intval($params['end_time'])
                    ]);
                }

                // 支持按角色ID筛选（使用FIND_IN_SET）
                if (!empty($params['role_id'])) {
                    $cityQuery->where('task.collector_role_id',$params['role_id']);
                }

                $cityStats = $cityQuery->select();

                foreach ($cityStats as $city) {
                    // 只返回name和value字段
                    $cityData[] = [
                        'name' => $city[$fieldToUse] ?? '',
                        'value' => $city['value']
                    ];
                }
            }

            // 根据参数决定返回的数据格式
            if (!empty($params['province_code'])) {
                // 传了province_code参数：返回空的fullMapData和该省的市数据
                return [
                    'fullMapData' => array_values($provinceStatsMap), // 包含name、value、level和cityCode的全国数据
                    'currentMapData' => $cityData, // 只包含name和value的市数据
                    'name' => $provinceName,
                    'cityCode' => $provinceCode,
                    'level' => 'province'
                ];
            } else {
                // 没传province_code参数：返回全国数据
                return [
                    'fullMapData' => array_values($provinceStatsMap), // 包含name、value、level和cityCode的全国数据
                    'currentMapData' => [], // 空数组
                    'name' => '全国',
                    'cityCode' => '100000',
                    'level' => 'province'
                ];
            }

        } catch (\Exception $e) {
            \think\Log::error('统计省份采集次数和TOP5项目方法失败: ' . $e->getMessage());
            // 返回默认数据
            $defaultData = [];
            $defaultTooltip = [];

            foreach (self::ALL_PROVINCES as $province) {
                $defaultData[] = ['name' => $province, 'value' => 0];
                $defaultTooltip[] = ['name' => $province, 'value' => []];
            }

            // 异常情况下的默认返回
            return [
                'fullMapData' => [], // 异常情况下返回空的fullMapData
                'currentMapData' => [], // 异常情况下返回空的currentMapData
                'name' => '全国',
                'cityCode' => '100000',
                'level' => 'province'
            ];
        }
    }

    /**
     * 省份代码转省份名称（使用6位数省级行政代码）
     */
    private static function codeToProvince($provinceCode)
    {
        // 确保输入为字符串
        $provinceCode = strval($provinceCode);

        // 如果是2位数代码，补全为6位
        if (strlen($provinceCode) == 2) {
            $provinceCode = $provinceCode . '0000';
        }

        $codeMap = [
            '110000' => '北京市',
            '120000' => '天津市',
            '130000' => '河北省',
            '140000' => '山西省',
            '150000' => '内蒙古自治区',
            '210000' => '辽宁省',
            '220000' => '吉林省',
            '230000' => '黑龙江省',
            '310000' => '上海市',
            '320000' => '江苏省',
            '330000' => '浙江省',
            '340000' => '安徽省',
            '350000' => '福建省',
            '360000' => '江西省',
            '370000' => '山东省',
            '410000' => '河南省',
            '420000' => '湖北省',
            '430000' => '湖南省',
            '440000' => '广东省',
            '450000' => '广西壮族自治区',
            '460000' => '海南省',
            '500000' => '重庆市',
            '510000' => '四川省',
            '520000' => '贵州省',
            '530000' => '云南省',
            '540000' => '西藏自治区',
            '610000' => '陕西省',
            '620000' => '甘肃省',
            '630000' => '青海省',
            '640000' => '宁夏回族自治区',
            '650000' => '新疆维吾尔自治区',
            '710000' => '台湾省',
            '810000' => '香港特别行政区',
            '820000' => '澳门特别行政区'
        ];

        return $codeMap[$provinceCode] ?? null;
    }

    /**
     * 格式化省份代码为6位数格式
     */
    private static function formatProvinceCode($code)
    {
        // 确保输入为字符串
        $code = strval($code);

        // 处理不同长度的代码
        if (strlen($code) == 2) {
            return $code . '0000';
        } elseif (strlen($code) < 6) {
            // 不足6位则在后面补零
            return str_pad($code, 6, '0', STR_PAD_RIGHT);
        } elseif (strlen($code) > 6) {
            // 超过6位则截取前6位
            return substr($code, 0, 6);
        }

        return $code;
    }
}