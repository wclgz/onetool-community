<?php
namespace iqiyi;
use GuzzleHttp\Client;
/**
 * 爱奇艺任务助手
 *
 * 覆盖爱奇艺的扫码登录、会员签到、抽奖、积分任务等。
 * 接口域名：passport.iqiyi.com / community.iqiyi.com / vip.iqiyi.com
 */
class Iqiyi {
    /** @var string 用户 UID（P00003） */
    public $uid;
    /** @var string 设备指纹（扫码登录时由服务端下发） */
    public $dfp = '';
    /** @var string 客户端 UA */
    public $user_agent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36';
    /** @var string P00001 登录令牌 */
    public $token;
    /** @var array 运行时配置 */
    public $config;
    /** @var string Cookie 串 */
    protected $cookie;
    public function __construct($token = null, $cookie = null, $config = [])
    {
        $this->token = $token;
        // $cookie 入参是 P00003（uid），单独保存，避免被完整 Cookie 串覆盖
        $this->uid = $cookie;
        $this->config = $config;
        $this->cookie = "P00001=" . $token . "; P00003=" . $cookie . ";";
    }
    /**
     * 获取登录二维码 token
     *
     * @return mixed
     */
    public function getLoginToken()
    {
        $url = 'https://passport.iqiyi.com/apis/qrcode/gen_login_token.action';
        $payload = array(
            'agenttype' => 1,
            'formSDK' => 1,
            'ptid' => '01010021010000000000',
            'sdk_version' => '1.0.0',
            'surl' => 1,
        );
        $response = $this->curl('POST', $url, $payload);
        $result = json_decode($response['body'] ?? '', true);
        if (!is_array($result) || empty($result['data']['token'])) {
            return array('data' => array());
        }
        return array('data' => array(
            'token' => $result['data']['token'],
            'url' => $result['data']['url'] ?? 'https://passport.iqiyi.com/apis/qrcode/show_qrcode.action?token=' . $result['data']['token'],
        ));
    }
    /**
     * 扫码登录
     *
     * @param mixed $token         登录 token
     *
     * @return mixed
     */
    public function qrLogin($token)
    {
        $url = 'https://passport.iqiyi.com/apis/qrcode/is_token_login.action';
        $payload = array(
            'agenttype' => 1,
            'formSDK' => 1,
            'ptid' => '01010021010000000000',
            'sdk_version' => '1.0.0',
            'token' => $token,
        );
        $response = $this->curl('POST', $url, $payload);
        $result = json_decode($response['body'] ?? '', true);
        if (!is_array($result) || ($result['code'] ?? '') !== 'A00000' || empty($result['data'])) {
            $msg = array('A00001' => '等待扫码', 'P00501' => '二维码已失效');
            return array('code' => 0, 'message' => $msg[$result['code'] ?? ''] ?? '等待扫码');
        }
        // 从响应头提取登录 Cookie（正则不匹配时该项留空，不用未定义下标）
        $header = $response['header'] ?? '';
        $pick = function ($name) use ($header) {
            return preg_match('/' . $name . '=(.*?);/', $header, $m) ? $m[1] : '';
        };
        $userinfo = $result['data']['userinfo'] ?? array();
        return array('code' => 200, 'data' => array(
            'uid' => $userinfo['uid'] ?? '',
            'nickname' => filterEmoji($userinfo['nickname'] ?? ''),
            'icon' => $userinfo['icon'] ?? '',
            'P00004' => $pick('P00004'),
            'P00001' => $pick('P00001'),
            'P00007' => $pick('P00007'),
            'P00003' => $pick('P00003'),
            'P00010' => $pick('P00010'),
            'P01010' => $pick('P01010'),
            'P00PRU' => $pick('P00PRU'),
            'dfp' => 'a100f5e778b5ba41e683ebfba7da5e825cff2f079721a89b118d95f6a7eaa99f62',
        ));
    }
    /**
     * 获取用户信息
     *
     * @return mixed
     */
    public function get_info() {
        $url = 'https://serv.vip.iqiyi.com/vipgrowth/query.action';
        $res = $this->curl('GET', $url, array(), $this->cookie);
        $arr=json_decode($res['body'] ?? '', true);
        return is_array($arr) ? $arr : array();
    }
    /**
     * 会员签到
     *
     * @return mixed
     */
    public function member_sign() {
        $userInfo=array();
        $userInfo["agentType"]="1";
        $userInfo["agentversion"]="1.0";
        $userInfo["appKey"]="basic_pcw";
        $userInfo["authCookie"]=$this->token;
        $userInfo["qyid"]=md5($this->strRandom(16));
        $userInfo["task_code"]="natural_month_sign";
        $userInfo["timestamp"]=$this->time_13();
        $userInfo["typeCode"]="point";
        $userInfo["userId"]=$this->uid;
        $sign_data=$userInfo;
        $userInfo=array();
        $userInfo["agentType"]="1";
        $userInfo["agentversion"]="1";
        $userInfo["authCookie"]=$this->token;
        $userInfo["qyid"]=md5($this->strRandom(16));
        $userInfo["taskCode"]="iQIYI_mofhr";
        $userInfo["verticalCode"]="iQIYI";
        $payload=$userInfo;
        $sign=$this->splice('|',$sign_data,'UKobMjDMsDoScuWOfp6F');
        $url = 'https://community.iqiyi.com/openApi/task/execute?' . http_build_query($sign_data) . '&sign=' . $sign;
        $jsonBody = array('natural_month_sign' => $payload);
        $res = $this->curl('POST', $url, $sign_data, $this->cookie, $jsonBody);
        $arr = json_decode($res['body'] ?? '', true);
        if (!is_array($arr)) {
            return array('code' => 0, 'message' => '签到响应解析失败');
        }
        if (($arr['code'] ?? '') === 'A00000' && ($arr['data']['code'] ?? '') === 'A0000') {
            $rewards = $arr['data']['data']['rewards'][0] ?? array();
            $quantity = $rewards['rewardCount'] ?? 0;
            $continued = $arr['data']['signDays'] ?? 0;
            return array('code' => 1, 'message' => '签到成功：获得积分' . $quantity . '，累计签到' . $continued . '天');
        }
        return array('code' => 0, 'message' => '签到失败：' . ($arr['data']['msg'] ?? $arr['message'] ?? '未知错误'));
    }
    /**
     * 每日抽奖
     *
     * @return mixed
     */
    public function lottery()
    {
        $url = 'https://iface2.iqiyi.com/aggregate/3.0/lottery_activity';
        $base = array(
            'app_k' => '0',
            'app_v' => '0',
            'platform_id' => 10,
            'dev_os' => '2.0.0',
            'dev_ua' => 'COL-AL10',
            'net_sts' => 1,
            'qyid' => md5($this->strRandom(16)),
            'psp_uid' => $this->uid,
            'psp_cki' => $this->token,
            'psp_status' => 3,
            'secure_v' => 1,
            'secure_p' => '0',
            'req_sn' => (string)(int)(microtime(true) * 1000),
        );

        // 1. 先查今日剩余抽奖次数
        $query = $base;
        $query['lottery_chance'] = 1;
        $res = $this->curl('GET', $url, $query, $this->cookie);
        $arr = json_decode($res['body'] ?? '', true);
        if (!is_array($arr)) {
            return array('code' => 0, 'message' => '抽奖查询失败');
        }
        $chance = (int)($arr['daysurpluschance'] ?? 0);
        if ($chance <= 0) {
            return array('code' => 1, 'message' => '今日抽奖次数已用完');
        }

        // 2. 逐次抽奖（最多 3 次）
        $draw = $base;
        $draw['lottery_chance'] = 0;
        $messages = array();
        $won = 0;
        for ($i = 0; $i < min($chance, 3); $i++) {
            $res = $this->curl('GET', $url, $draw, $this->cookie);
            $arr = json_decode($res['body'] ?? '', true);
            if (!is_array($arr)) {
                $messages[] = '第' . ($i + 1) . '次抽奖请求失败';
                continue;
            }
            if (($arr['code'] ?? -1) == 0) {
                $won++;
                $messages[] = '第' . ($i + 1) . '次抽奖成功';
            } else {
                $messages[] = '第' . ($i + 1) . '次抽奖失败：' . ($arr['kv']['msg'] ?? '未知错误');
            }
        }
        return array(
            'code' => $won > 0 ? 1 : 0,
            'message' => '抽奖完成：' . implode('；', $messages),
        );
    }

    /**
     * 积分任务-热门
     *
     * @return mixed
     */
    public function score_hot()
    {
        // 积分任务：热门内容（完成任务 + 领取奖励两步）
        $salt = 'UKobMjDMsDoScuWOfp6F';
        $signData = array(
            'agenttype' => 1, 'agentversion' => 0, 'appKey' => 'basic_pcw', 'appver' => 0,
            'authCookie' => $this->token, 'channelCode' => 'paopao_pcw', 'dfp' => $this->dfp,
            'scoreType' => 1, 'srcplatform' => 1, 'typeCode' => 'point', 'userId' => $this->uid,
            'user_agent' => $this->user_agent, 'verticalCode' => 'iQIYI',
        );
        $sign = $this->getsgin($this->splice('|', $signData, $salt));
        $q = $signData;
        $q['sign'] = $sign;
        $complete = 'https://community.iqiyi.com/openApi/task/complete?' . http_build_query($q);
        $reward = 'https://community.iqiyi.com/openApi/score/getReward?' . http_build_query($q);
        $res = json_decode($this->http_request($complete), true);
        $drew = json_decode($this->http_request($reward), true);
        $okComplete = is_array($res) && ($res['code'] ?? '') === 'A00000';
        $okReward = is_array($drew) && ($drew['code'] ?? '') === 'A00000';
        return array(
            'code' => ($okComplete && $okReward) ? 1 : 0,
            'message' => ($okComplete && $okReward) ? '热门积分任务完成' : '热门积分任务未完成',
        );
    }

    /**
     * 积分任务-视频
     *
     * @return mixed
     */
    public function score_video()
    {
        // 积分任务：观看视频（最多提交 3 次）
        $salt = 'UKobMjDMsDoScuWOfp6F';
        $signData = array(
            'agenttype' => 1, 'agentversion' => 0, 'appKey' => 'basic_pcw', 'appver' => 0,
            'authCookie' => $this->token, 'channelCode' => 'view_pcw', 'dfp' => $this->dfp,
            'scoreType' => 1, 'srcplatform' => 1, 'typeCode' => 'point', 'userId' => $this->uid,
            'user_agent' => $this->user_agent, 'verticalCode' => 'iQIYI',
        );
        $sign = $this->getsgin($this->splice('|', $signData, $salt));
        $q = $signData;
        $q['sign'] = $sign;
        $url = 'https://community.iqiyi.com/openApi/score/add?' . http_build_query($q);
        $ok = 0;
        for ($i = 0; $i < 3; $i++) {
            $res = json_decode($this->http_request($url), true);
            if (is_array($res) && ($res['code'] ?? '') === 'A00000') {
                $ok++;
            }
        }
        return array(
            'code' => $ok > 0 ? 1 : 0,
            'message' => $ok > 0 ? "视频积分任务完成 {$ok} 次" : '视频积分任务未完成',
        );
    }

    /**
     * 积分任务-签到
     *
     * @return mixed
     */
    public function score_sign() {
        // 签名串：按固定顺序拼接参数，末尾追加签名盐值
        $data = 'agenttype=1|agentversion=0|appKey=basic_pca|appver=0|authCookie=' . $this->token
            . '|channelCode=sign_pcw|dfp=' . $this->dfp
            . '|scoreType=1|srcplatform=1|typeCode=point|userId=' . $this->uid
            . '|user_agent=' . $this->user_agent
            . '|verticalCode=iQIYI|DO58SzN6ip9nbJ4QkM8H';
        $sgin = $this->getsgin($data);
        $url = 'https://community.iqiyi.com/openApi/score/add?authCookie=' . urlencode($this->token)
            . '&userId=' . urlencode($this->uid)
            . '&channelCode=sign_pcw&agenttype=1&agentversion=0&appKey=basic_pca&appver=0&srcplatform=1&typeCode=point&verticalCode=iQIYI&scoreType=1&user_agent=' . urlencode($this->user_agent)
            . '&dfp=' . urlencode($this->dfp)
            . '&sign=' . $sgin;
        $raw=$this->http_request($url);
        $arr=json_decode($raw, true);
        if (!is_array($arr)) {
            return array('code' => 0, 'message' => '积分任务响应解析失败');
        }
        if (($arr['code'] ?? '') === 'A00000') {
            return array('code' => 1, 'message' => '积分任务完成');
        }
        return array('code' => 0, 'message' => '积分任务未完成：' . ($arr['message'] ?? '未知错误'));
    }
    /**
     * VIP 日常任务
     *
     * @return mixed
     */
    public function vipDailyTask() {
        // VIP 日常任务：会员签到 + 每日抽奖（复用已验证的方法，避免猜测未验证的 taskCode）
        $sign = $this->member_sign();
        $lottery = $this->lottery();
        return array(
            'code' => (($sign['code'] ?? 0) == 1 || ($lottery['code'] ?? 0) == 1) ? 1 : 0,
            'message' => '会员签到：' . ($sign['message'] ?? '') . '；每日抽奖：' . ($lottery['message'] ?? ''),
        );
    }
    /**
     * VIP 其他任务
     *
     * @return mixed
     */
    public function vipOtherTask() {
        // VIP 其他任务：会员签到 + 每日抽奖
        $sign = $this->member_sign();
        $lottery = $this->lottery();
        return array(
            'code' => (($sign['code'] ?? 0) == 1 || ($lottery['code'] ?? 0) == 1) ? 1 : 0,
            'message' => '会员签到：' . ($sign['message'] ?? '') . '；每日抽奖：' . ($lottery['message'] ?? ''),
        );
    }
    /**
     * 开始请求
     *
     * @param mixed $taskCode
     *
     * @return mixed
     */
    public function start(string $taskCode)
    {
        // 统一任务上报入口：按 taskCode 提交积分/成长值任务
        $url = 'https://community.iqiyi.com/openApi/task/execute?' . http_build_query(array(
            'agentType' => 1,
            'agentversion' => '1.0',
            'appKey' => 'basic_pcw',
            'authCookie' => $this->token,
            'taskCode' => $taskCode,
            'typeCode' => 'point',
            'userId' => $this->uid,
        ));
        $res = $this->curl('GET', $url, array(), $this->cookie);
        $arr = json_decode($res['body'] ?? '', true);
        return array(
            'code' => (is_array($arr) && ($arr['code'] ?? '') === 'A00000') ? 1 : 0,
            'message' => is_array($arr) ? ($arr['message'] ?? '') : '任务请求失败',
        );
    }
    /**
     * 生成随机串
     *
     * @param mixed $len           长度
     *
     * @return mixed
     */
    public function strRandom($len)
    {
        // 生成指定位数的随机字母数字串
        $chars = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $out = '';
        for ($i = 0; $i < (int)$len; $i++) {
            $out .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $out;
    }
    /**
     * 13 位时间戳
     *
     * @return mixed
     */
    public function time_13()
    {
        // 13 位毫秒时间戳
        return (string)(int)(microtime(true) * 1000);
    }
    /**
     * 拼接签名串
     *
     * @param mixed $str           字符串
     * @param mixed $para
     * @param mixed $sign          签名/标识
     *
     * @return mixed
     */
    public function splice($str, $para, $sign = null)
    {
        // 按分隔符拼接 "key=value" 序列，末尾追加签名盐值
        $parts = array();
        if (is_array($para)) {
            foreach ($para as $k => $v) {
                $parts[] = $k . '=' . $v;
            }
        }
        $joined = implode($str, $parts);
        return $sign !== null && $sign !== '' ? $joined . $str . $sign : $joined;
    }
    /**
     * 生成签名
     *
     * @param mixed $data          数据数组
     *
     * @return mixed
     */
    public function getsgin($data)
    {
        // 爱奇艺任务签名：对拼接串取 MD5
        return md5($data);
    }
    /**
     * HTTP 请求
     *
     * @param mixed $url           请求地址
     * @param mixed $data          数据数组
     *
     * @return mixed
     */
    public function http_request($url, $data = null)
    {
        // 发起 GET/POST 请求并返回原始响应体
        if ($data !== null) {
            $url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($data);
        }
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_COOKIE, $this->cookie);
        $raw = curl_exec($ch);
        curl_close($ch);
        return $raw === false ? '' : $raw;
    }
    /**
     * 发送 HTTP 请求
     *
     * @param mixed $method        请求方法
     * @param mixed $url           请求地址
     * @param mixed $params        参数
     * @param mixed $cookie        Cookie
     * @param mixed $json  
     *
     * @return mixed
     */
    public function curl(string $method= '' ,string $url= '' ,array $params=[],string $cookie=null,array $json=[]) {
        $client = new \GuzzleHttp\Client(array('timeout' => 30, 'verify' => true, 'allow_redirects' => true));
        $options = array('headers' => array('User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'));
        if ($method == 'GET' || strtoupper($method) == 'GET') {
            if (count($params)) $options['query'] = $params;
        }
        else {
            $options['form_params'] = $params;
        }
        if ($cookie) {
            $options['headers']['Cookie'] = $cookie;
        }
        if ($json) {
            $options['json'] = $json;
        }
        $response = $client->request(strtoupper($method ?: 'GET'), $url, $options);
        $header = '';
        foreach ($response->getHeaders() as $name => $values) {
            $header .= $name . ': ' . implode(', ', $values) . "\r\n";
        }
        return array('header' => $header, 'body' => $response->getBody()->getContents());
    }
}