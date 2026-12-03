<?php

namespace app\api\controller;

use app\common\controller\Api;
use app\common\model\SystemConfig;

/**
 * 首页接口
 */
class Index extends Api
{
    protected $noNeedLogin = ['*'];
    protected $noNeedRight = ['*'];

    /**
     * 首页
     *
     */
    public function index()
    {
        $this->success('请求成功');
    }

    /**
     * 用户协议
     */
    public function agreement()
    {
        $result = SystemConfig::getGroupAttribute('agreement', 'user_agreement');
        $this->success('请求成功', $result);
    }

    /**
     * 隐私协议
     */
    public function privacy()
    {
        $result = SystemConfig::getGroupAttribute('agreement', 'privacy_agreement');
        $this->success('请求成功', $result);
    }
}
