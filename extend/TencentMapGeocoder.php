<?php


class TencentMapGeocoder
{

    private $apiKey;
    private $baseUrl = 'https://apis.map.qq.com/ws/geocoder/v1/';

    /**
     * 构造函数
     *
     * @param string $apiKey 腾讯地图API密钥
     */
    public function __construct($apiKey)
    {
        $this->apiKey = $apiKey;
    }

    /**
     * 执行地理编码请求（坐标转地址）
     *
     * @param float $lat 纬度
     * @param float $lng 经度
     * @param array $params 额外参数
     * @return array 解析后的数据
     * @throws Exception
     */
    public function geocode($lat, $lng, $params = [])
    {
        // 构建请求参数
        $queryParams = array_merge([
            'location' => $lat . ',' . $lng,
            'key' => $this->apiKey,
            'get_poi' => $params['get_poi'] ?? 0, // 是否返回周边POI
            'poi_options' => $params['poi_options'] ?? '', // POI选项
            'coord_type' => $params['coord_type'] ?? 5, // 坐标类型，5表示WGS84
        ], $params);

        // 移除空值参数
        $queryParams = array_filter($queryParams, function ($value) {
            return $value !== null && $value !== '';
        });

        // 构建请求URL
        $url = $this->baseUrl . '?' . http_build_query($queryParams);

        // 发送请求
        $response = $this->sendRequest($url);

        // 解析响应
        return $this->parseResponse($response);
    }

    /**
     * 发送HTTP请求
     *
     * @param string $url 请求URL
     * @return string 响应内容
     * @throws Exception
     */
    private function sendRequest($url)
    {
        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
            ],
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);

        curl_close($ch);

        if ($error) {
            throw new Exception('CURL请求失败: ' . $error);
        }

        if ($httpCode !== 200) {
            throw new Exception('HTTP请求失败，状态码: ' . $httpCode);
        }

        return $response;
    }

    /**
     * 解析API响应
     *
     * @param string $response JSON响应
     * @return array 解析后的数据
     * @throws Exception
     */
    private function parseResponse($response)
    {
        $data = json_decode($response, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception('JSON解析失败: ' . json_last_error_msg());
        }

        if ($data['status'] !== 0) {
            throw new Exception('API请求失败: ' . ($data['message'] ?? '未知错误'));
        }

        return $this->formatAddress($data);
    }

    /**
     * 格式化数据：省份，城市，详细地址
     */
    public function formatAddress($data)
    {
        $result = $data['result'] ?? [];

        $address = '';
        if (!empty($result['formatted_addresses']['standard_address'])) {
            $address = $result['formatted_addresses']['standard_address'];
        }

        if (empty($address) && !empty($result['address_component']['recommend'])) {
            $address = $result['address_component']['recommend'];
        }
        if (empty($address) && !empty($result['address'])) {
            $address = $result['address'];
        }
        if (empty($address)) {
            $address = $result['address_component']['province'] .
                $result['address_component']['city'] .
                ($result['address_component']['district'] ?? '') .
                ($result['address_component']['street'] ?? '') .
                ($result['address_component']['street_number'] ?? '');
        }

        return [
            'province' => $result['address_component']['province'] ?? '',
            'city' => $result['address_component']['city'] ?? '',
            'district' => $result['address_component']['district'] ?? '',
            'adcode' => $result['ad_info']['adcode'] ?? '',
            'city_code' => $result['ad_info']['city_code'] ?? '',
            'address' => $address,
            'lat' => $result['location']['lat'] ?? 0,
            'lng' => $result['location']['lng'] ?? 0,
        ];
    }

    /**
     * 格式化结果数据
     */
    private function formatResult($data)
    {
        $result = $data['result'] ?? [];

        return [
            'basic_info' => [
                'address' => $result['address'] ?? '',
                'formatted_addresses' => $result['formatted_addresses'] ?? [],
                'address_component' => $result['address_component'] ?? [],
                'ad_info' => $result['ad_info'] ?? [],
                'address_reference' => $result['address_reference'] ?? [],
                'poi_count' => $result['poi_count'] ?? 0,
            ],
            'location' => [
                'lat' => $result['location']['lat'] ?? 0,
                'lng' => $result['location']['lng'] ?? 0,
            ],
            'pois' => $this->formatPois($result['pois'] ?? []),
            'raw_data' => $data // 原始数据
        ];
    }

    /**
     * 格式化POI数据
     */
    private function formatPois($pois)
    {
        $formattedPois = [];

        foreach ($pois as $poi) {
            $formattedPois[] = [
                'id' => $poi['id'] ?? '',
                'title' => $poi['title'] ?? '',
                'address' => $poi['address'] ?? '',
                'category' => $poi['category'] ?? '',
                'location' => [
                    'lat' => $poi['location']['lat'] ?? 0,
                    'lng' => $poi['location']['lng'] ?? 0,
                ],
                'ad_info' => $poi['ad_info'] ?? [],
                'distance' => $poi['_distance'] ?? 0,
                'direction' => $poi['_dir_desc'] ?? '',
            ];
        }

        return $formattedPois;
    }

    /**
     * 获取完整的地址字符串
     */
    public function getFullAddress($parsedData)
    {
        $component = $parsedData['basic_info']['address_component'] ?? [];
        $parts = [
            $component['province'] ?? '',
            $component['city'] ?? '',
            $component['district'] ?? '',
            $component['street'] ?? '',
            $component['street_number'] ?? '',
        ];

        return implode('', array_filter($parts));
    }

    /**
     * 获取最近的POI
     */
    public function getNearestPoi($parsedData)
    {
        if (empty($parsedData['pois'])) {
            return null;
        }

        $nearest = null;
        foreach ($parsedData['pois'] as $poi) {
            if ($nearest === null || $poi['distance'] < $nearest['distance']) {
                $nearest = $poi;
            }
        }

        return $nearest;
    }

    /**
     * 按距离排序POI
     */
    public function sortPoisByDistance($parsedData, $ascending = true)
    {
        $pois = $parsedData['pois'];
        usort($pois, function ($a, $b) use ($ascending) {
            return $ascending ? $a['distance'] <=> $b['distance'] : $b['distance'] <=> $a['distance'];
        });

        return $pois;
    }

    /**
     * 批量地理编码
     */
    public function batchGeocode($locations, $params = [])
    {
        $results = [];

        foreach ($locations as $index => $location) {
            try {
                $results[$index] = $this->geocode($location['lat'], $location['lng'], $params);
            } catch (Exception $e) {
                $results[$index] = ['error' => $e->getMessage()];
            }
        }

        return $results;
    }
}