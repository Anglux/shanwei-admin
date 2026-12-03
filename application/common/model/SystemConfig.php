<?php

namespace app\common\model;

use Exception;
use think\addons\Service;
use think\Cache;
use think\Db;
use think\Model;

class SystemConfig extends Model
{
// 表名
    protected $table = 'system_config';
    // 开启自动写入时间戳字段
    protected $autoWriteTimestamp = 'int';
    // 定义时间戳字段名
    protected $createTime = 'createtime';
    protected $updateTime = 'updatetime';

    protected $resultSetType = 'collection';


    // 分组
    const GROUP_BASE      = 'base';



    /**
     * @param false $cache
     * @return mixed
     */
    public static function getAllAttributes($cache = false)
    {
        return Cache::remember('config', function () {
            $configList = SystemConfig::where([])->select();

            $results = [];
            foreach ($configList as $item) {
                if (empty($results[$item['group']])) {
                    $results[$item['group']] = [];
                }
                $results[$item['group']][$item['key']] = $item['value'];
            }

            return $results;
        }, $cache ? 300 : 1);
    }

    /**
     * @param $attributes
     */
    public static function saveAllAttributes($attributes)
    {
        Db::transaction(function () use ($attributes) {
            foreach ($attributes as $group => $attribute) {
                foreach ($attribute as $key => $value) {
                    if (!$config = SystemConfig::get(compact('group', 'key'))) {
                        $config = new SystemConfig();
                        $config['group'] = $group;
                    }
                    $config['key'] = $key;
                    $config['value'] = trim($value);
                    $config->allowField(true)->save();
                    Cache::rm('config:' . $group . ':' . $key);
                }
                Cache::rm('config:' . $group);
            }
            Cache::rm('config');
        });
    }

    /**
     * @param $group
     * @param $field
     * @param string $default
     * @param false $cache
     * @return mixed
     */
    public static function getGroupAttribute($group, $field, $default = '', $cache = false)
    {
        return Cache::remember('config:' . $group . ':' . $field, function () use ($group, $field, $default) {
            $config = SystemConfig::get(['group' => $group, 'key' => $field]);

            return $config ? $config['value'] : $default;
        }, $cache ? 300 : 1);
    }


    public static function saveShopConfig($params): bool
    {
        $name = 'shop';
        $config = get_addon_fullconfig($name);

        foreach ($config as $k => &$v) {
            if (isset($params[$v['name']])) {
                if ($v['type'] == 'array') {
                    $params[$v['name']] = is_array($params[$v['name']]) ? $params[$v['name']] : (array)json_decode($params[$v['name']], true);
                    $value = $params[$v['name']];
                } else {
                    $value = is_array($params[$v['name']]) ? implode(',', $params[$v['name']]) : $params[$v['name']];
                }
                $v['value'] = $value;
            }
        }

        try {
            //更新配置文件
            set_addon_fullconfig($name, $config);
            Service::refresh();
            return true;
        } catch (Exception $e) {
            return false;
        }
    }
}