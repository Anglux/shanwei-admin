<?php

namespace app\admin\controller;

use app\common\model\SystemConfig as ConfigModel;
use app\common\controller\Backend;

class Config extends Backend
{

    /**
     * @var ConfigModel
     */
    protected $model;

    protected $noNeedRight = ['groupList'];

    public function _initialize()
    {
        parent::_initialize();
        $this->model = new ConfigModel();
    }

    /**
     * 基础设置
     */
    public function index()
    {
        if ($this->request->isPost()) {
            $params = $this->request->post("row/a");
            if ($params) {
                if (isset($params['form_type']) && $params['form_type'] == 'shop') {
                    unset($params['form_type']);
                    $saveResult = ConfigModel::saveShopConfig($params);
                    if (!$saveResult) {
                        $this->error('保存失败');
                    }
                    $this->success();
                } else {
                    ConfigModel::saveAllAttributes($params);
                    $this->success();
                }

            }
            $this->error(__('Parameter %s can not be empty', ''));
        }

        $row = ConfigModel::getAllAttributes();
        $this->view->assign('row', $row);

        //epay addon
        $epayInfo = get_addon_info('epay');
        $epayConfig = get_addon_fullconfig('epay');

        $this->view->assign("epay", ['info' => $epayInfo, 'config' => $epayConfig, 'tips' => []]);
        $this->view->assign("epay_url", url('/addon/config?name=epay'));

        // address addon
        $addressInfo = get_addon_info('address');
        $addressConfig = get_addon_fullconfig('address');
        $this->view->assign("address", ['info' => $addressInfo, 'config' => $addressConfig, 'tips' => [
            'title'  => '温馨提示',
            'value'  => '请先申请对应地图的Key，配置后再使用',
            'extend' => 'alert-danger-light',
        ]]);
        $this->view->assign("address_url", url('/addon/config?name=address'));

        // shop addon
        $shopInfo = get_addon_info('shop');
        $shopConfig = get_addon_fullconfig('shop');
        $this->view->assign("shop", ['info' => $shopInfo, 'config' => $shopConfig]);

        return $this->view->fetch();
    }

    public function add()
    {
        return;
    }

    public function edit($ids = null)
    {
        return;
    }

    public function del($ids = null)
    {
        return;
    }

    public function multi($ids = null)
    {
        return;
    }
}