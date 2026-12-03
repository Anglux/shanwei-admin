<?php

namespace app\api\service;

use GeoIp2\Database\Reader;

class GeoLiteService
{

    public function getCityByIp()
    {
        // 获取用户的 IP 地址
        $ip = $this->getUserIP();
//        $ip = '8.149.241.64';
//        $ip = '139.79.41.199';
//        $ip = '80.241.222.123';
//        $ip = '189.136.182.100';
//        $ip = '91.213.227.150';
//        $ip = '117.70.22.123';

        // GeoIP2 数据库路径
        $databasePath = ROOT_PATH . 'public/data/GeoLite2-City.mmdb';

        // 查询用户的时区
        $userTimezone = $this->getUserTimezone($ip, $databasePath);

        // 设置全局时区
        if ($userTimezone) {
            date_default_timezone_set($userTimezone);
            echo "User's timezone: " . $userTimezone . "\n";
        }

        echo "\n\r";

        echo date_default_timezone_get();

        echo "\n\r";

        echo date('Y-m-d H:i:s');

        echo "\n\r";

        return 'OK';
    }

    // 获取用户的 IP 地址
    private function getUserIP()
    {
        if (!empty($_SERVER['HTTP_CLIENT_IP'])) {   // 检查代理服务器 IP
            return $_SERVER['HTTP_CLIENT_IP'];
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) { // 检查代理服务器 IP
            return $_SERVER['HTTP_X_FORWARDED_FOR'];
        } else {
            return $_SERVER['REMOTE_ADDR']; // 直接获取用户的 IP 地址
        }
    }

    // 查询用户的时区
    private function getUserTimezone($ip, $databasePath)
    {
        try {
            $reader = new Reader($databasePath);
            $record = $reader->city($ip);
            if ($record && $record->location && $record->location->timeZone) {
                return $record->location->timeZone;
            } else {
                return null; // 没有时区信息
            }
        } catch (\Exception $e) {
            echo 'Error: ' . $e->getMessage();
            return null; // 查询失败
        }
    }

}