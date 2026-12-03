<?php

namespace app\api\service;

use app\api\library\WeixinConfig;
use app\common\model\Order;
use app\common\model\SystemConfig;
use EasyWeChat\Factory;
use fast\Http;
use think\Db;
use think\Exception;
use think\exception\ErrorException;
use think\exception\ThrowableError;
use think\Log;

class WeixinService
{
    protected $app;
    protected $payment;

    public function __construct()
    {
        $this->app = Factory::miniProgram(WeixinConfig::load());
        $wxmini_appid = SystemConfig::getGroupAttribute(SystemConfig::GROUP_BASE, 'wxmini_appid');
        $pay_config = \app\common\model\Config::getByGroup('wxpayment');
        $payment_config = [
            // 必要配置
            'app_id' => $wxmini_appid ?? '',
            'mch_id' => $pay_config['mch_id'] ?? '',
            'key' => $pay_config['mch_key'] ?? '',   // API 密钥
            // 如需使用敏感接口（如退款、发送红包等）需要配置 API 证书路径(登录商户平台下载 API 证书)
            'cert_path' => EXTEND_PATH . 'wechat_pay_key/apiclient_cert.pem', // XXX: 绝对路径！！！！
            'key_path' => EXTEND_PATH . 'wechat_pay_key/apiclient_key.pem',  // XXX: 绝对路径！！！！
            'notify_url' => '',     // 你也可以在下单时单独设置来想覆盖它
        ];
        $this->payment = Factory::payment($payment_config);
    }

    /**
     * 登录
     * @param $code
     * @return array|\EasyWeChat\Kernel\Support\Collection|object|\Psr\Http\Message\ResponseInterface|string
     * @throws Exception
     * @throws ThrowableError
     * @throws \EasyWeChat\Kernel\Exceptions\InvalidConfigException
     */
    public function wxlogin($code)
    {
        try {
            $result = $this->app->auth->session($code);
            if (isset($result['errcode'])) throw new Exception($result['errmsg']);
        } catch (ThrowableError $e) {
            throw $e;
        } catch (Exception $e) {
            throw $e;
        }
        return $result;
    }

    /**
     * 手机号解密
     * @param $session_key
     * @param $iv
     * @param $encryptedData
     * @return array
     * @throws Exception
     * @throws ThrowableError
     * @throws \EasyWeChat\Kernel\Exceptions\DecryptException
     */
    public function wxNumberEncrypted($session_key, $iv, $encryptedData)
    {
        try {
            $result = $this->app->encryptor->decryptData($session_key, $iv, $encryptedData);

        } catch (ThrowableError $e) {
            throw $e;
        } catch (Exception $e) {
            throw $e;
        }
        return $result;
    }

    /**
     * 信息解密
     * @param $session_key
     * @param $iv
     * @param $encryptedData
     * @return mixed
     * @throws Exception
     * @throws ThrowableError
     */
    public function wxEncrypted($session_key, $iv, $encryptedData)
    {
        try {
            $result = $this->app->encryptor->decryptData($session_key, $iv, $encryptedData);

        } catch (ThrowableError $e) {
            throw $e;
        } catch (Exception $e) {
            throw $e;
        }
        return $result;
    }

    /**
     * 获取access_token
     */
    public function get_token()
    {
        $token = $this->app->access_token->getToken();
        return $token;
    }

    /**
     * 获取access_token
     */
    public function getToken()
    {
        $token = $this->app->access_token->getToken();
        return $token['access_token'];
    }

    /**
     * 获取手机号
     * @param $code
     */
    public function getPhoneNumber($code)
    {
        $token = $this->getToken();

        try {
            $data = Http::post("https://api.weixin.qq.com/wxa/business/getuserphonenumber?access_token=" . $token, json_encode(['code' => $code]));
            $data = json_decode($data, true);
            if ($data['errcode'] != '0') {
                throw new Exception("获取手机号失败");
            }
        } catch (ErrorException $exception) {

            throw $exception;
        }


        return $data['phone_info'];
    }

    /**
     * 生成统一订单
     */
    public function union_order($order)
    {

        $orderinfo = [
            'body' => $order['body'],
            'out_trade_no' => $order['order_no'],
            'total_fee' => (int)($order['pay_price'] * 100),
            //'spbill_create_ip'  => '123.12.12.123', // 可选，如不传该参数，SDK 将会自动获取相应 IP 地址
            'notify_url' => $order['notify_url'], // 支付结果通知网址，如果不设置则会使用配置里的默认地址
            'trade_type' => 'JSAPI', // 请对应换成你的支付方式对应的值类型
            'openid' => $order['openid'],
        ];
        try {
            $wxpay = $this->payment->order->unify($orderinfo);
            return $this->payment->jssdk->bridgeConfig($wxpay['prepay_id'], false);
        } catch (Exception $e) {
            return [];
        }
    }

    /**
     * 支付回调
     */
    public function notify($table)
    {
        Log::write('接收到微信回调进入service：' . date('Y-m-d H:i:s'));
        $response = $this->payment->handlePaidNotify(function ($message, $fail) use ($table) {
            // 你的逻辑
            Log::write('微信支付回调handlePaidNotify：' . json_encode($message));

            $order_no = $message['out_trade_no'];
            switch ($table) {
                case 'course_order':
                case 'tutoring_order':
                    Db::startTrans();
                    try {
                        Order::pay_notify($order_no);
                        Db::commit();
                        Log::write('微信支付回调handlePaidNotify：更新订单信息commit');
                    } catch (Exception $e) {
                        Db::rollback();
                        Log::write("订单({$table})支付回调失败：" . $e->getMessage());
                        return $e->getMessage();
                    }
                    break;
                default:
                    // 处理其他情况
                    break;
            }

            Log::write('微信支付回调handlePaidNotify：处理完成');
            return true;
        });

        Log::write('微信支付回调handlePaidNotify：返回结果'. $response );

        $response->send();
    }
}