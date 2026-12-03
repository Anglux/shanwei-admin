<?php

namespace app\api\controller;

use app\common\controller\Api;
use app\common\model\SystemConfig;
use TencentMapGeocoder;
use think\Db;

class Test extends Api
{
    protected $noNeedLogin = ['*'];
    protected $noNeedRight = ['*'];

    public function get()
    {

        $result = $this->updateTaskGeocode();
        print_r($result);
        die;

        $lat = '22.281508';
        $lng = '113.945842';
        $qqMapKey = SystemConfig::getGroupAttribute('qq', 'map_key');
        $geocoder = new TencentMapGeocoder($qqMapKey);
        // 单个坐标解析
        $result = $geocoder->geocode($lat, $lng, []);
        $saveData['collection_address'] = $result['address'] ?? '';
        $saveData['province'] = $result['province'] ?? '';
        $saveData['city'] = $result['city'] ?? '';
        $provinceCode = Db::name('data_area')->where([
            'level' => 'province',
            'pid' => 0,
            'name' => $saveData['province'],
        ])->value('id');
        $saveData['province_code'] = $provinceCode ?? null;
        $saveData['city_code'] = $result['city_code'] ?? null;
        $saveData['image'] = $params['image'] ?? '';
        $saveData['collection_time'] = time(); // 任务采集时间

        print_r($saveData);die;

        if (extension_loaded('gd')) {
            echo 'GD 扩展已安装';
            print_r(gd_info());
        } else {
            echo 'GD 扩展未安装';
        }
die;

        $service = new \app\api\service\ToolchainService();
        try {

//        $result = $service->vidGenerate();
//        $result = $service->taskChain(7);
        $result = $service->hashQuery('0x636e2e76b2ff990c0017550974253df1661c39f3f2de0b24f00eae9fcbdf337d');
        var_dump($result);die;
        }catch (\Exception $e){
            var_dump($e->getMessage());die;
        }
    }


    public function updateTaskGeocode()
    {
        // 1. 查询需要处理的数据
        $tasks = Db::name('task')
            ->field('latitude, longitude')
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->whereNull('region_code')
            ->group('latitude, longitude')
            ->order('latitude, longitude')
            ->select();

        if (empty($tasks)) {
            return ['code' => 0, 'msg' => '没有找到需要处理的数据'];
        }

        // 2. 获取腾讯地图密钥
        $qqMapKey = SystemConfig::getGroupAttribute('qq', 'map_key');
        if (empty($qqMapKey)) {
            return ['code' => 0, 'msg' => '腾讯地图密钥未配置'];
        }

        $geocoder = new TencentMapGeocoder($qqMapKey);
        $successCount = 0;
        $errorCount = 0;

        // 3. 遍历处理每条数据
        foreach ($tasks as $task) {
            try {
                $lat = $task['latitude'];
                $lng = $task['longitude'];

                // 调用地理编码接口
                $result = $geocoder->geocode($lat, $lng, []);

                if (empty($result) || !isset($result['adcode'])) {
                    $errorCount++;
                    continue;
                }

                // 4. 处理行政区划代码
                $adcode = $result['adcode'];
                $provinceCode = substr($adcode, 0, 2) . '0000';
                $cityCode = substr($adcode, 0, 4) . '00';

                // 5. 更新数据
                $updateData = [
                    'province' => $result['province'] ?? '',
                    'city' => $result['city'] ?? '',
                    'region' => $result['district'] ?? '',
                    'province_code' => $provinceCode,
                    'city_code' => $cityCode,
                    'region_code' => $adcode
                ];

                $updateResult = Db::name('task')
                    ->where('latitude', $lat)
                    ->where('longitude', $lng)
                    ->update($updateData);

                if ($updateResult !== false) {
                    $successCount++;
                } else {
                    $errorCount++;
                }

                // 添加延迟避免频繁请求
//                usleep(200000);
                // 暂停1秒
                sleep(1);

            } catch (\Exception $e) {
                echo $e->getMessage();
                $errorCount++;
            }
        }

        return [
            'code' => 1,
            'msg' => "处理完成！成功: {$successCount} 条，失败: {$errorCount} 条",
            'data' => [
                'success' => $successCount,
                'error' => $errorCount,
                'total' => count($tasks)
            ]
        ];
    }
}