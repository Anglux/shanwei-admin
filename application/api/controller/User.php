<?php

namespace app\api\controller;

use app\api\service\WeixinService;
use app\common\controller\Api;
use app\common\library\Ems;
use app\common\library\Sms;
use app\common\model\SystemConfig;
use app\common\model\UserThird;
use Exception;
use fast\Random;
use think\Config;
use think\Db;
use think\exception\ThrowableError;
use think\Log;
use think\Validate;
use function fast\array_get;

/**
 * 会员接口
 */
class User extends Api
{
    protected $noNeedLogin = ['wxlogin', 'getmobile', 'login', 'mobilelogin', 'register', 'resetpwd', 'changeemail', 'changemobile', 'third'];
    protected $noNeedRight = '*';

    public function _initialize()
    {
        parent::_initialize();

        if (!Config::get('fastadmin.usercenter')) {
            $this->error(__('User center already closed'));
        }

    }

    public function wxlogin()
    {
        $param = $this->request->only(['code', 'platform']);
        $platform = array_get($param, 'platform', 'wxmini');
        $wx = new WeixinService();
        try {
            switch ($platform) {
                case 'wxmini':

                    $wxmini_appid = SystemConfig::getGroupAttribute(SystemConfig::GROUP_BASE, 'wxmini_appid');

                    if (!$wxmini_appid) {
                        throw new Exception("请正确配置微信信息");
                    }

                    if ($param['code'] == '0c3kePk') {
                        // 测试用户
                        $wxData = [
                            'session_key' => "4gjE7eZv\/v0BJXVCl8exog==",
                            'openid'      => "oUjdDvjVW3xX3uZ_p8Z5ykshTKso",
                        ];
                    } else {
                        $wxData = $wx->wxlogin($param['code']);
                    }
                    Log::info("wxlogin data: " . json_encode($wxData));

                    $third = UserThird::where('platform', $platform)->where('openid', $wxData['openid'])->find();

                    // 模拟登录
                    if (!$third) {
                        // 用户不存在，创建新用户
                        list($userId, $third) = $this->createWxUser($platform, $wxData);
                    } else {
                        // 用户存在，使用已有用户ID
                        $userId = $third->user_id;
                    }

                    // 直接登录用户
                    Log::info("wxlogin userId: " . $userId);
                    $loginStatus = $this->auth->direct($userId);
                    if (!$loginStatus) {
                        $third->delete();
                        $this->error('登录失败，请重新登录');
                    }
                    $userinfo = $this->auth->getUserinfo();

                    // 构造返回数据
                    $data = [
                        'userinfo' => $userinfo,
                        'third'    => $third ? [
                            'third_id' => $third->id,
                            'openname' => $third->openname,
                            'binding'  => 1
                        ] : null
                    ];

                    break;
                case 'wxpublic':

                    break;
            }
        } catch (ThrowableError $e) {
            $this->error($e->getMessage());
        } catch (Exception $e) {
            $this->error($e->getMessage());
        }
        $this->success('登录成功', $data);

    }

    /**
     * 创建小程序登录用户
     * @param $data
     */
    private function createWxUser($platform, $data)
    {
        Db::startTrans();
        try {
            // 截取$data['openid']后6位
            $username = 'yyfx_' . substr($data['openid'], -6);

            // 创建user账号
            $ip = request()->ip();
            $time = time();

            $params = [
                'username'  => $username,
                'nickname'  => $username,
                'password'  => Random::alnum(),
                'email'     => '',
                'mobile'    => '',
                'level'     => 1,
                'score'     => 0,
                'avatar'    => '',
                'salt'      => Random::alnum(),
                'jointime'  => $time,
                'joinip'    => $ip,
                'logintime' => $time,
                'loginip'   => $ip,
                'prevtime'  => $time,
                'status'    => 'normal'
            ];

            $user_config = \app\common\model\Config::getByGroup('user');
            if (isset($user_config['avatar'])) {
                $params['avatar'] = cdnurl($user_config['avatar'], true);
            }

            $params['password'] = $this->auth->getEncryptPassword($params['password'], $params['salt']);

            $user = \app\common\model\User::create($params, true);

            // 创建第三方账号
            $third_data = [
                'platform'     => $platform,
                'user_id'      => $user->id,
                'openname'     => '',
                'openid'       => $data['openid'],
                'unionid'      => $data['unionid'] ?? '',
                'access_token' => $data['session_key'],
                'logintime'    => time()
            ];
            $third = UserThird::create($third_data);

            Db::commit();

        } catch (Exception $e) {
            Db::rollback();
            $this->error($e->getMessage());
        }

        return [$user->id, $third];
    }

    /**
     * @ApiTitle (获取手机号)
     * @ApiParams (name="third_id", type="int", required=true, description="第三方id")
     * @ApiParams (name="code", type="string", required=true, description="code")
     */
    public function getmobile()
    {
        $param = $this->request->only(['third_id', 'code']);
        $iv = $this->request->param('iv', null, null);
        $encryptedData = $this->request->param('encryptedData', null, null);
        $wx = new WeixinService();
        $third = UserThird::where('user_id', $this->auth->id)->find();
        if (!$third) $this->error('未找到third数据', [], 40001);

        Db::startTrans();
        try {
            //新版本授权
            if ($code = array_get($param, 'code')) {
                $data = $wx->getPhoneNumber($code);
            } else if ($iv && $encryptedData) {
                $data = $wx->wxEncrypted($third['access_token'], $iv, $encryptedData);
            } else {
                throw new \think\Exception("获取手机号参数错误");
            }
            if (!$data) {
                throw new Exception("获取手机号失败");
            }

            $mobile = $data['phoneNumber'];
            $userId = $this->auth->id;
            $userModel = new \app\common\model\User();

            // 查询是否已有该手机号的用户
            $existingUser = $userModel->where('mobile', $mobile)->find();

            if ($existingUser) {
                // 如果已有该手机号的用户，则删除旧用户（需谨慎）
                $existingUser->delete();

                // 更新第三方绑定关系
                $third->user_id = $userId;
                $third->save();
            }

            // 绑定手机号到当前用户
            $updateResult = $userModel->where('id', $userId)->update(['mobile' => $mobile]);
            if (!$updateResult) {
                throw new Exception("更新手机号失败");
            }

            // 构造返回数据
            $userinfo = $this->auth->getUserinfo();
            $data = [
                'userinfo' => $userinfo,
                'third'    => $third
            ];

        } catch (ThrowableError $e) {
            Db::rollback();
            $this->error($e->getMessage());
        } catch (Exception $e) {
            Db::rollback();
            $this->error($e->getMessage());
        }
        Db::commit();
        $this->success(__('绑定成功'), $data);
    }

    /**
     * 会员中心
     */
    public function index()
    {
        $this->success('', ['welcome' => $this->auth->nickname]);
    }

    /**
     * 会员登录
     *
     * @ApiMethod (POST)
     * @ApiParams (name="account", type="string", required=true, description="账号")
     * @ApiParams (name="password", type="string", required=true, description="密码")
     */
    public function login()
    {
        // $account = $this->request->post('account');
        $account = $this->request->post('mobile');
        $password = $this->request->post('password');
        if (!$account || !$password) {
            $this->error(__('Invalid parameters'));
        }
        $ret = $this->auth->login($account, $password);
        if ($ret) {
            $data = ['userinfo' => $this->auth->getUserinfo()];
            $this->success(__('Logged in successful'), $data);
        } else {
            $this->error($this->auth->getError());
        }
    }

    /**
     * 手机验证码登录
     *
     * @ApiMethod (POST)
     * @ApiParams (name="mobile", type="string", required=true, description="手机号")
     * @ApiParams (name="captcha", type="string", required=true, description="验证码")
     */
    public function mobilelogin()
    {
        $mobile = $this->request->post('mobile');
        $captcha = $this->request->post('captcha');
        if (!$mobile || !$captcha) {
            $this->error(__('Invalid parameters'));
        }
        if (!Validate::regex($mobile, "^1\d{10}$")) {
            $this->error(__('Mobile is incorrect'));
        }
        if (!Sms::check($mobile, $captcha, 'mobilelogin')) {
            $this->error(__('Captcha is incorrect'));
        }
        $user = \app\common\model\User::getByMobile($mobile);
        if ($user) {
            if ($user->status != 'normal') {
                $this->error(__('Account is locked'));
            }
            //如果已经有账号则直接登录
            $ret = $this->auth->direct($user->id);
        } else {
            $ret = $this->auth->register($mobile, Random::alnum(), '', $mobile, []);
        }
        if ($ret) {
            Sms::flush($mobile, 'mobilelogin');
            $data = ['userinfo' => $this->auth->getUserinfo()];
            $this->success(__('Logged in successful'), $data);
        } else {
            $this->error($this->auth->getError());
        }
    }

    /**
     * 注册会员
     *
     * @ApiMethod (POST)
     * @ApiParams (name="username", type="string", required=true, description="用户名")
     * @ApiParams (name="password", type="string", required=true, description="密码")
     * @ApiParams (name="email", type="string", required=true, description="邮箱")
     * @ApiParams (name="mobile", type="string", required=true, description="手机号")
     * @ApiParams (name="code", type="string", required=true, description="验证码")
     */
    public function register()
    {
        $username = $this->request->post('username');
        $password = $this->request->post('password');
        $email = $this->request->post('email');
        $mobile = $this->request->post('mobile');
        $code = $this->request->post('code');
        if (!$username || !$password) {
            $this->error(__('Invalid parameters'));
        }
        if ($email && !Validate::is($email, "email")) {
            $this->error(__('Email is incorrect'));
        }
        if ($mobile && !Validate::regex($mobile, "^1\d{10}$")) {
            $this->error(__('Mobile is incorrect'));
        }
        $ret = Sms::check($mobile, $code, 'register');
        if (!$ret) {
            $this->error(__('Captcha is incorrect'));
        }
        $ret = $this->auth->register($username, $password, $email, $mobile, []);
        if ($ret) {
            $data = ['userinfo' => $this->auth->getUserinfo()];
            $this->success(__('Sign up successful'), $data);
        } else {
            $this->error($this->auth->getError());
        }
    }

    /**
     * 退出登录
     * @ApiMethod (POST)
     */
    public function logout()
    {
        if (!$this->request->isPost()) {
            $this->error(__('Invalid parameters'));
        }
        $this->auth->logout();
        $this->success(__('Logout successful'));
    }

    /**
     * 修改会员个人信息
     *
     * @ApiMethod (POST)
     * @ApiParams (name="avatar", type="string", required=true, description="头像地址")
     * @ApiParams (name="username", type="string", required=true, description="用户名")
     * @ApiParams (name="nickname", type="string", required=true, description="昵称")
     * @ApiParams (name="bio", type="string", required=true, description="个人简介")
     */
    public function profile()
    {
        $user = $this->auth->getUser();
        $username = $this->request->post('username');
        $nickname = $this->request->post('nickname');
        $bio = $this->request->post('bio');
        $avatar = $this->request->post('avatar', '', 'trim,strip_tags,htmlspecialchars');
        if ($username) {
            $exists = \app\common\model\User::where('username', $username)->where('id', '<>', $this->auth->id)->find();
            if ($exists) {
                $this->error(__('Username already exists'));
            }
            $user->username = $username;
        }
        if ($nickname) {
            $exists = \app\common\model\User::where('nickname', $nickname)->where('id', '<>', $this->auth->id)->find();
            if ($exists) {
                $this->error(__('Nickname already exists'));
            }
            $user->nickname = $nickname;
        }
        $user->bio = $bio;
        $user->avatar = $avatar;
        $user->save();
        $this->success();
    }

    /**
     * 修改邮箱
     *
     * @ApiMethod (POST)
     * @ApiParams (name="email", type="string", required=true, description="邮箱")
     * @ApiParams (name="captcha", type="string", required=true, description="验证码")
     */
    public function changeemail()
    {
        $user = $this->auth->getUser();
        $email = $this->request->post('email');
        $captcha = $this->request->post('captcha');
        if (!$email || !$captcha) {
            $this->error(__('Invalid parameters'));
        }
        if (!Validate::is($email, "email")) {
            $this->error(__('Email is incorrect'));
        }
        if (\app\common\model\User::where('email', $email)->where('id', '<>', $user->id)->find()) {
            $this->error(__('Email already exists'));
        }
        $result = Ems::check($email, $captcha, 'changeemail');
        if (!$result) {
            $this->error(__('Captcha is incorrect'));
        }
        $verification = $user->verification;
        $verification->email = 1;
        $user->verification = $verification;
        $user->email = $email;
        $user->save();

        Ems::flush($email, 'changeemail');
        $this->success();
    }

    /**
     * 修改手机号
     *
     * @ApiMethod (POST)
     * @ApiParams (name="mobile", type="string", required=true, description="手机号")
     * @ApiParams (name="captcha", type="string", required=true, description="验证码")
     */
    public function changemobile()
    {
        $user = $this->auth->getUser();
        $mobile = $this->request->post('mobile');
        $captcha = $this->request->post('captcha');
        if (!$mobile || !$captcha) {
            $this->error(__('Invalid parameters'));
        }
        if (!Validate::regex($mobile, "^1\d{10}$")) {
            $this->error(__('Mobile is incorrect'));
        }
        if (\app\common\model\User::where('mobile', $mobile)->where('id', '<>', $user->id)->find()) {
            $this->error(__('Mobile already exists'));
        }
        $result = Sms::check($mobile, $captcha, 'changemobile');
        if (!$result) {
            $this->error(__('Captcha is incorrect'));
        }
        $verification = $user->verification;
        $verification->mobile = 1;
        $user->verification = $verification;
        $user->mobile = $mobile;
        $user->save();

        Sms::flush($mobile, 'changemobile');
        $this->success();
    }

    /**
     * 第三方登录
     *
     * @ApiMethod (POST)
     * @ApiParams (name="platform", type="string", required=true, description="平台名称")
     * @ApiParams (name="code", type="string", required=true, description="Code码")
     */
    public function third()
    {
        $url = url('user/index');
        $platform = $this->request->post("platform");
        $code = $this->request->post("code");
        $config = get_addon_config('third');
        if (!$config || !isset($config[$platform])) {
            $this->error(__('Invalid parameters'));
        }
        $app = new \addons\third\library\Application($config);
        //通过code换access_token和绑定会员
        $result = $app->{$platform}->getUserInfo(['code' => $code]);
        if ($result) {
            $loginret = \addons\third\library\Service::connect($platform, $result);
            if ($loginret) {
                $data = [
                    'userinfo'  => $this->auth->getUserinfo(),
                    'thirdinfo' => $result
                ];
                $this->success(__('Logged in successful'), $data);
            }
        }
        $this->error(__('Operation failed'), $url);
    }

    /**
     * 重置密码
     *
     * @ApiMethod (POST)
     * @ApiParams (name="mobile", type="string", required=true, description="手机号")
     * @ApiParams (name="newpassword", type="string", required=true, description="新密码")
     * @ApiParams (name="captcha", type="string", required=true, description="验证码")
     */
    public function resetpwd()
    {
        $type = $this->request->post("type", "mobile");
        $mobile = $this->request->post("mobile");
        $email = $this->request->post("email");
        $newpassword = $this->request->post("newpassword");
        $captcha = $this->request->post("captcha");
        if (!$newpassword || !$captcha) {
            $this->error(__('Invalid parameters'));
        }
        //验证Token
        if (!Validate::make()->check(['newpassword' => $newpassword], ['newpassword' => 'require|regex:\S{6,30}'])) {
            $this->error(__('Password must be 6 to 30 characters'));
        }
        if ($type == 'mobile') {
            if (!Validate::regex($mobile, "^1\d{10}$")) {
                $this->error(__('Mobile is incorrect'));
            }
            $user = \app\common\model\User::getByMobile($mobile);
            if (!$user) {
                $this->error(__('User not found'));
            }
            $ret = Sms::check($mobile, $captcha, 'resetpwd');
            if (!$ret) {
                $this->error(__('Captcha is incorrect'));
            }
            Sms::flush($mobile, 'resetpwd');
        } else {
            if (!Validate::is($email, "email")) {
                $this->error(__('Email is incorrect'));
            }
            $user = \app\common\model\User::getByEmail($email);
            if (!$user) {
                $this->error(__('User not found'));
            }
            $ret = Ems::check($email, $captcha, 'resetpwd');
            if (!$ret) {
                $this->error(__('Captcha is incorrect'));
            }
            Ems::flush($email, 'resetpwd');
        }
        //模拟一次登录
        $this->auth->direct($user->id);
        $ret = $this->auth->changepwd($newpassword, '', true);
        if ($ret) {
            $this->success(__('Reset password successful'));
        } else {
            $this->error($this->auth->getError());
        }
    }
}
