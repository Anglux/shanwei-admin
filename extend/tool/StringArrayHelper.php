<?php

namespace tool;

class StringArrayHelper
{
    /**
     * 检查逗号分隔的字符串中是否包含某个值
     */
    public static function contains($commaString, $searchValue)
    {
        if (empty($commaString)) return false;

        $array = explode(',', $commaString);
        return in_array($searchValue, $array);
    }

    /**
     * 将逗号分隔字符串转为数组
     */
    public static function toArray($commaString)
    {
        if (empty($commaString)) return [];
        return explode(',', $commaString);
    }

    /**
     * 将数组转为逗号分隔字符串
     */
    public static function toString($array)
    {
        if (empty($array)) return '';
        return implode(',', $array);
    }

    /**
     * 获取逗号分隔字符串中的元素数量
     */
    public static function getCount($commaString)
    {
        if (empty($commaString)) return 0;
        return count(explode(',', $commaString));
    }
}