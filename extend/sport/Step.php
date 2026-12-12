<?php

namespace sport;

/**
 * 小米运动（华米 Zepp）步数助手
 *
 * 通过小米运动开放接口完成账号登录、设备绑定与步数上传。
 * 主要流程：
 *   1. getAccess()  用手机号+密码换取 access_token
 *   2. login()      用 access_token 换取登录态（token_info）
 *   3. bind()       把虚拟设备绑定到账号
 *   4. step()       上传指定范围的随机步数
 *
 * 接口域名：
 *   api-user.huami.com      令牌申请
 *   account.huami.com       账号登录
 *   api-mifit-cn2.zepp.com  设备绑定
 *   api-mifit-cn.huami.com  步数数据上传
 */
class Step
{

    /** @var string 登录成功后保存的原始响应（含 token_info / thirdparty_info） */
    public $cookiezt;


    /** @var string 小米运动用户 ID */
    protected $user_id;


    /** @var string 登录令牌 */
    protected $login_token;


    /** @var string 应用令牌 */
    protected $app_token;


    /** @var array 任务配置：username / password / step_start / step_stop */
    protected $config;


    /**
     * 初始化步数助手
     *
     * @param string|null $user_id     用户 ID（绑定成功后回填）
     * @param string|null $login_token 登录令牌
     * @param string|null $app_token   应用令牌
     * @param array       $config      任务配置
     */
    public function __construct($user_id = null, $login_token = null, $app_token = null, $config = [])
    {
        $this->user_id = $user_id;
        $this->login_token = $login_token;
        $this->app_token = $app_token;
        $this->config = $config;
    }


    /**
     * 申请访问令牌
     *
     * 走小米运动注册接口，用手机号与密码换一个一次性 access_token，
     * 响应是 303 跳转，Location 里带 access=xxx& 参数。
     *
     * @param string $cell     手机号（不带 +86）
     * @param string $password 账号密码
     * @return string 原始响应（含响应头，用于正则提取 token）
     */
    public function getAccess($cell, $password)
    {
        // 手机号统一加国际冠字
        $cell = '+86' . $cell;

        $url = 'https://api-user.huami.com/registrations/' . $cell . '/tokens';

        // 固定客户端参数，redirect_uri 是小米运动写死的成功页
        $params = array(
            'client_id' => 'HuaMi',
            'password' => $password,
            'redirect_uri' => 'https://s3-us-west-2.amazonaws.com/hm-registration/successsignin.html',
            'token' => 'access',
        );

        $postData = http_build_query($params);
        $headers = $this->buildHeaders();

        // 带 HEADER 返回，方便从 Location 头里抠 access_token
        return $this->curl($url, $postData, null, $headers);
    }


    /**
     * 绑定虚拟设备
     *
     * 登录成功后需要往账号里绑一台"手机设备"，步数才能通过
     * band_data 接口上传。这里生成一套随机的设备标识（MAC /
     * device_id / SN / UUID）提交给 Zepp 设备绑定接口。
     *
     * @param string $userid   用户 ID
     * @param string $apptoken 应用令牌
     * @return string 接口响应
     */
    public function bind($userid, $apptoken)
    {
        $headers = $this->buildHeaders();

        // 1. 先查一下账号下已有的设备
        $deviceListUrl = 'https://api-mifit-cn2.zepp.com/users/' . $userid . '/devices?enableMultiDevice=true';
        $this->curl($deviceListUrl, 0, null, $headers);

        // 2. 生成一套随机设备标识
        $uuid = $this->generateUUID();
        $mac = $this->generateMacAddress();
        $deviceId = $this->generateDeviceId();
        $sn = $this->generateSnCode();

        // 3. 提交设备绑定（POST JSON，r 参数为随机 UUID 防重放，需带 apptoken）
        $bindUrl = 'https://api-mifit-cn2.zepp.com/v1/device/binds.json?r=' . $uuid;
        $headers[] = 'apptoken: ' . $apptoken;
        $headers[] = 'Content-Type: application/json';
        $bindPayload = json_encode(array(
            'device_id' => $deviceId,
            'device_type' => 'android',
            'firmware_version' => 'V1.0',
            'hardware_version' => 'V1.0',
            'mac_address' => $mac,
            'serial_number' => $sn,
            'uuid' => $uuid,
        ), JSON_UNESCAPED_UNICODE);
        return $this->curl($bindUrl, $bindPayload, null, $headers, true);
    }


    /**
     * 生成随机 MAC 地址（aa:bb:cc:dd:ee:ff 形式）
     *
     * @return string
     */
    private function generateMacAddress()
    {
        $mac = '';
        for ($i = 0; $i < 6; $i++) {
            $mac .= sprintf('%02x', mt_rand(0, 0xff));
            if ($i < 5) {
                $mac .= ':';
            }
        }
        return $mac;
    }


    /**
     * 生成随机设备号（16 位数字）
     *
     * @return string
     */
    private function generateDeviceId()
    {
        $deviceId = '';
        for ($i = 0; $i < 16; $i++) {
            $deviceId .= mt_rand(0, 9);
        }
        return $deviceId;
    }


    /**
     * 生成随机序列号（8 位大写字母）
     *
     * @return string
     */
    private function generateSnCode()
    {
        $sn = '';
        for ($i = 0; $i < 8; $i++) {
            $sn .= chr(mt_rand(65, 90));
        }
        return $sn;
    }


    /**
     * 生成 UUID（md5 格式化，非标准 v4）
     *
     * @return string 8-4-4-4-12 形式
     */
    private function generateUUID()
    {
        $data = md5(uniqid(mt_rand(), true));
        return substr($data, 0, 8) . '-' . substr($data, 8, 4) . '-' . substr($data, 12, 4)
            . '-' . substr($data, 16, 4) . '-' . substr($data, 20, 12);
    }


    /**
     * 账号登录（完整流程：取令牌 → 换登录态 → 绑设备）
     *
     * @param string $cell     手机号
     * @param string $password 密码
     * @return array 解码后的登录响应
     */
    public function login($cell, $password)
    {
        // 1. 拿 access_token（响应头 Location 里）
        $accessResponse = $this->getAccess($cell, $password);
        preg_match('/access=(.*?)&/', $accessResponse, $matches);
        $accessToken = $matches[1] ?? '';

        // 2. 用 access_token 换正式登录态
        $url = 'https://account.huami.com/v2/client/login';
        $params = array(
            'app_name' => 'com.xiaomi.hm.health',
            'app_version' => '4.6.0',
            'code' => $accessToken,
            'country_code' => 'CN',
            'device_id' => $this->generateUUID(),
            'device_model' => 'phone',
            'grant_type' => 'access_token',
            'third_name' => 'huami',
        );
        $headers = $this->buildHeaders();
        // 只取响应体：带头会让 json_decode 直接失败
        $response = $this->curl($url, http_build_query($params), null, $headers, true);
        $result = json_decode($response, true);
        if (!is_array($result) || !isset($result['token_info']['user_id'])) {
            return null;
        }

        // 3. 绑定设备，否则步数上传会被拒
        $this->bind($result['token_info']['user_id'], $result['token_info']['app_token']);

        return $result;
    }


    /**
     * 上传步数
     *
     * 先用配置里的账号密码登录，再往 band_data 接口提交
     * [step_start, step_stop] 区间内的随机步数。
     *
     * @return string 接口响应
     */
    public function step()
    {
        // 登录并保存登录态
        $loginResult = $this->login($this->config['username'], $this->config['password']);
        // 登录失败（null）才标记失效，成功置 0，避免把结果数组当真值
        $this->cookiezt = $loginResult === null ? 1 : 0;

        // 随机步数：优先用任务配置的区间，否则默认 10000~20000
        if (isset($this->config['step_start'], $this->config['step_stop'])) {
            $steps = mt_rand($this->config['step_start'], $this->config['step_stop']);
        } else {
            $steps = mt_rand(10000, 20000);
        }

        $url = 'https://api-mifit-cn.huami.com/v1/data/band_data.json?&t=' . time();
        $date = date('Y-m-d');
        // 小米运动标准 band_data 上报结构（与官方 App 一致）
        $payload = array(
            'date' => $date,
            'data' => array(
                array(
                    'data_hr' => '//',
                    'date' => $date,
                    'goal' => 8000,
                    'summary' => array(
                        'calories' => (int)($steps * 0.04),
                        'distance' => (int)($steps * 0.7),
                        'steps' => $steps,
                    ),
                    'type' => 1,
                    'values' => array(
                        array('steps' => $steps, 'distance' => (int)($steps * 0.7), 'calories' => (int)($steps * 0.04), 'type' => 1),
                    ),
                ),
            ),
            'source' => 1,
            'type' => 0,
        );
        $headers = $this->buildHeaders();
        $headers[] = 'Content-Type: application/json';
        // 上传必须带 apptoken 鉴权
        $cookie = 'apptoken=' . ($this->app_token ?? '') . ';';

        return $this->curl($url, json_encode($payload, JSON_UNESCAPED_UNICODE), $cookie, $headers, true);
    }


    /**
     * 生成随机 IP（用于伪造请求头，规避风控）
     *
     * @return string 点分十进制 IP
     */
    private function randIP()
    {
        return mt_rand(1, 255) . '.' . mt_rand(0, 255) . '.' . mt_rand(0, 255) . '.' . mt_rand(1, 254);
    }


    /**
     * 发送 HTTP 请求（curl 封装）
     *
     * 默认带上小米运动 App 的 User-Agent 与伪造 IP 头。
     *
     * @param string     $url        请求地址
     * @param mixed      $data       POST 数据（为空则 GET）
     * @param string|null $cookie    Cookie
     * @param array|null  $httpheader 额外请求头
     * @return string 原始响应（含响应头）
     */
    public function curl($url, $data = null, $cookie = null, $httpheader = null, $bodyOnly = false)
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
        // 需要从 Location 头提取 token 的调用保留响应头；纯 JSON 调用只取 body，避免 json_decode 失败
        curl_setopt($ch, CURLOPT_HEADER, $bodyOnly ? 0 : 1);

        // 基础请求头：伪造 IP + 中文语言 + keep-alive + 移动端 UA
        $headers = array(
            'X-Real-IP: ' . $this->randIP(),
            'X-Forwarded-For: ' . $this->randIP(),
            'CLIENT-IP: ' . $this->randIP(),
            'Accept-Language: zh-CN,zh;q=0.8',
            'Connection: keep-alive',
            'User-Agent: Mozilla/5.0 (iPhone; CPU iPhone OS 13_4_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148',
        );

        if ($httpheader) {
            $headers = array_merge($headers, (array)$httpheader);
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        if ($data) {
            curl_setopt($ch, CURLOPT_POST, 1);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
        }
        if ($cookie) {
            curl_setopt($ch, CURLOPT_COOKIE, $cookie);
        }

        $response = curl_exec($ch);
        curl_close($ch);
        return $response;
    }


    /**
     * 构造通用请求头（IP 伪造 + 语言）
     *
     * @return array
     */
    private function buildHeaders()
    {
        return array(
            'X-Real-IP: ' . $this->randIP(),
            'X-Forwarded-For: ' . $this->randIP(),
            'CLIENT-IP: ' . $this->randIP(),
            'Accept-Language: zh-CN,zh;q=0.8',
            'Connection: keep-alive',
        );
    }
}
