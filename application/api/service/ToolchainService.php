<?php

namespace app\api\service;

use app\common\model\SystemConfig;
use app\common\model\ToolchainVid;
use fast\Date;
use think\Cache;
use think\Db;
use think\Log;

class ToolchainService
{
    private $appid;
    private $appkey;

    public function __construct()
    {
        $appid = SystemConfig::getGroupAttribute('toolchain', 'app_id');
        $appkey = SystemConfig::getGroupAttribute('toolchain', 'app_key');
        $this->appid = $appid ?? '';
        $this->appkey = $appkey ?? '';
    }

    /**
     * 生成带签名的 Token 请求参数
     *
     * @return array ['appid', 'nonce', 'timestamp', 'signature']
     */
    public function generateTokenRequest()
    {
        $nonce = bin2hex(random_bytes(8));
        $timestamp = (string)time();

        $signString = sprintf(
            "appid=%s&appkey=%s&nonce=%s&timestamp=%s",
            $this->appid,
            $this->appkey,
            $nonce,
            $timestamp
        );

        $signature = hash('sha256', strtolower($signString));

        return [
            'appid' => $this->appid,
            'nonce' => $nonce,
            'signature' => $signature,
            'timestamp' => $timestamp,
        ];
    }

    public function getToken()
    {
        $token = Cache::get('toolchain_token');
        if ($token) {
            return $token;
        }

        $tokenRequest = $this->generateTokenRequest();
        $data = postCurl('https://developer.veplatform.cn/api/v2/tokens', $tokenRequest);
        $dataArr = json_decode($data, true);
        if ($dataArr['code'] != 'common.success') {
            return false;
        }

        $token = $dataArr['data']['token'];
        $expire = ($dataArr['data']['expire'] ?? 86400) - 6400;

        Cache::set('toolchain_token', $token, $expire);

        return $token;
    }

    public function vidGenerate($quantity = 1000)
    {
        $requestNo = Cache::get('toolchain_vid_requestNo');
        if (!$requestNo) {
            $requestNo = 'shanwei' . date('YmdHis') . rand(1000, 9999);
        }

        // 批量⽣产VID

        $data = postCurl('https://developer.veplatform.cn/api/v2/vid/generate', [
            'quantity' => $quantity,
            'requestNo' => $requestNo,
        ],
            'json',
            [
                'x-api-token: ' . $this->getToken(),
            ]);

        $data = json_decode($data, true);

        if ($data['code'] != 'common.success') {
            Cache::set('toolchain_vid_requestNo', $requestNo, 86400);
            throw new \Exception($data['message']);
            return false;
        }

        if (isset($data['data']['status']) && $data['data']['status'] == 'PROCESSING') {
            Cache::set('toolchain_vid_requestNo', $requestNo, 86400);
            throw new \Exception('VID 生成中' . json_encode($data));
            return false;
        }

        if (isset($data['data']['status']) && $data['data']['status'] == 'SUCCESS' && is_array($data['data']['vidList'])) {
            $vidList = $data['data']['vidList'];
            $requestNo = $data['data']['requestNo'];
            $url = $data['data']['url'];
            $currentTime = time();
            $insertAll = [];
            foreach ($vidList as $vid) {
                $insertAll[] = [
                    'request_no' => $requestNo,
                    'vid' => $vid,
                    'url' => $url,
                    'createtime' => $currentTime,
                ];
            }

            Db::startTrans();
            try {

                // 批量更新
                $result = (new ToolchainVid())->insertAll($insertAll);

                Cache::rm('toolchain_vid_requestNo');

                Db::commit();
            } catch (\Exception $e) {
                Db::rollback();
                return false;
            }
        }

        return true;
    }

    /**
     * 任务上链
     */
    public function taskChain($taskId)
    {
        // 获取任务信息
        $task = (new \app\common\model\Task())->where('id', $taskId)->find();
        if (!$task) {
            throw new \Exception('任务不存在');
        }
        // 判断任务是否上链
        if ($task->toolchain_vid->chain_status == 'SUCCESS') {
            throw new \Exception('任务已上链');
        }

        // 任务信息转0x开头的hash值，⼗六进制
        $dataHash = hash('sha256', json_encode($task));

        // 从数据库中查询可用的vid
        $toolchainVid = (new ToolchainVid())->where('task_id', 0)->order('createtime', 'asc')->find();
        if (!$toolchainVid) {
            // 没有可用的vid，添加生成vid的队列
            $this->addVidQueue();
            throw new \Exception('没有可用的vid');
        }
        $vid = $toolchainVid->vid;

        $uid = SystemConfig::getGroupAttribute('toolchain', 'owner_uid');
        // 任务上链
        $data = [
            'requestNo' => 'ch' . date('YmdHis') . rand(1000, 9999),
            'operatorUID' => $uid,
            'hashList' => [
                [
                    'dataHash' => $dataHash,
                    'vid' => $vid,
                ]
            ],
        ];

        $result = postCurl('https://developer.veplatform.cn/api/v2/provenance/hash/create', $data,
            'json',
            [
                'x-api-token: ' . $this->getToken(),
            ]);

        if ($result['code'] == 'common.success') {
            // 更新任务上链记录
            $toolchainVid->chain_status = $result['data']['orderStatus'] ?? 'PROCESSING';
            $toolchainVid->chain_request_no = $data['requestNo'];
            $toolchainVid->task_id = $taskId;
            $toolchainVid->save();
            return true;
        }
        return false;
    }

    public function addVidQueue()
    {
        Cache::set('addVidQueue', 1);
    }

    public function batchTaskChain($hashList)
    {
        $uid = SystemConfig::getGroupAttribute('toolchain', 'owner_uid');
        // 任务上链
        $chain_request_no = 'ch' . date('YmdHis') . rand(1000, 9999);
        $data = [
            'requestNo' => $chain_request_no,
            'operatorUID' => $uid,
            'hashList' => $hashList
        ];

        $result = postCurl('https://developer.veplatform.cn/api/v2/provenance/hash/create', $data,
            'json',
            [
                'x-api-token: ' . $this->getToken(),
            ]);
print_r($result);die;
        Log::write('批量任务上链结果' . $result);

        if (is_string($result)) {
            $result = json_decode($result, true);
        }

        if ($result['code'] == 'common.success') {
            return [
                'chain_status' => $result['data']['orderStatus'] ?? 'PROCESSING',
                'chain_request_no' => $chain_request_no
            ];
        }
        return ['errorMsg' => $result['data']['errorMsg'] ?? '上传区块链失败'];
    }

    public function hashQuery($vid)
    {
        $result = postCurl('https://developer.veplatform.cn/api/v2/provenance/hash/query', [
            'vid' => $vid,
        ],
            'json',
            [
                'x-api-token: ' . $this->getToken(),
            ]);

        if (is_string($result)) {
            $result = json_decode($result, true);
        }

        if ($result['code'] == 'common.success' && !empty($result['data']['txId'])) {
            // 查询成功
            $tx_id = $result['data']['txId'] ?? '';
            if (empty($tx_id)) {
                return false;
            }
            return [
                'vid' => $vid,
                'tx_id' => $tx_id,
                'chain_status' => 'SUCCESS'
            ];
        }
        return false;
    }


}