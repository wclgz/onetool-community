<?php

namespace xiaoheihe;

use GuzzleHttp\Client;

/**
 * 小黑盒（Heybox）账号助手
 *
 * 提供账号密码登录与每日签到能力。登录时手机号/密码先用服务端
 * 下发的 RSA 公钥加密再提交；签到需要带上 heybox_id + pkey
 * 组成的 Cookie。
 *
 * 说明：新版小黑盒签到还需要 hkey 签名（见 extend/xiaoheihe/Hkeyencode.php），
 * 若服务端开启签名校验，sign() 需补充 hkey 参数。
 */
class BlackBox
{
    /** @var int 登录态失效标记 */
    public $cookiezt = 0;


    /** @var string 请求 Cookie：heybox_id=xx; pkey=xx; */
    private $cookie;


    /** @var string 小黑盒用户 ID */
    private $heybox_id;


    /** @var string 登录密钥 pkey */
    private $pkey;


    /** @var string 登录接口 RSA 公钥（1024 位，服务端固定） */
    private $publickey = 'MIGfMA0GCSqGSIb3DQEBAQUAA4GNADCBiQKBgQDZgjVwAiKTjZ55nG+mW6r3TSU4'
        . 'ECvNYqDMIS/bhCj2QaH5GI/KZb2TBp+CBvUj9SLFnmJQ0kzHzHoGZCQ88VevCffF'
        . '7JePGF9cmKQqotlfTKbV4oxV5iLz7JSG6b/Vg7AXtrTolNtWsa8HiB0tI0YClYaQ'
        . 'lOXm4UxLeSxQwSFETwIDAQAB';


    /**
     * 初始化
     *
     * @param string $heybox_id 小黑盒用户 ID
     * @param string $pkey      登录密钥
     */
    public function __construct($heybox_id = '', $pkey = '')
    {
        $this->heybox_id = $heybox_id;
        $this->pkey = $pkey;
        $this->cookie = "heybox_id={$heybox_id}; pkey={$pkey};";
    }


    /**
     * 账号密码登录
     *
     * 手机号与密码分别用 RSA 公钥加密后 base64 提交。
     *
     * @param string $phone    手机号
     * @param string $password 密码
     * @return string 接口响应（JSON）
     */
    public function login(string $phone, string $password)
    {
        $params = array(
            'phone_num' => $this->rsaEncrypt($phone),
            'pwd' => $this->rsaEncrypt($password),
        );

        $urlpath = '/account/login/';
        $url = 'https://api.xiaoheihe.cn' . $urlpath;

        return $this->jsonResponse($this->curl('POST', $url, $urlpath, $params));
    }


    /**
     * 每日签到
     *
     * @return string 接口响应（JSON）
     */
    public function sign()
    {
        $urlpath = '/task/sign_v3/sign';
        $url = 'https://api.xiaoheihe.cn' . $urlpath;

        // 新版签到需要 hkey 签名（时间戳与 nonce 同源生成，保证可复现）
        $nonce = bin2hex(random_bytes(8));
        $hkey = (new \xiaoheihe\Hkeyencode($urlpath, (string)time(), $nonce))->encode();
        $params = array(
            'heybox_id' => $this->heybox_id,
            '_time' => (string)time(),
            'nonce' => $nonce,
            'hkey' => $hkey,
        );

        return $this->jsonResponse($this->curl('GET', $url, $urlpath, $params, $this->cookie));
    }


    /**
     * 生成随机设备 ID（xxxx-xxxx-xxxx-x 形式）
     *
     * @return string
     */
    private function generateDeviceId()
    {
        return sprintf('%04x-%04x-%04x-%x',
            mt_rand(0, 0xffff), mt_rand(0, 0xffff),
            mt_rand(0, 0xffff), mt_rand(0, 0xf));
    }


    /**
     * RSA 公钥加密（PKCS#1 v1.5）+ Base64
     *
     * @param string $str 明文
     * @return string Base64 密文
     */
    private function jsonResponse($raw)
    {
        $data = json_decode((string)$raw, true);
        if (!is_array($data)) {
            return array('code' => 0, 'message' => '小黑盒接口响应无效');
        }
        if (!isset($data['code']) || $data['code'] != 200) {
            $this->cookiezt = 1;
        }
        // 保证 message 键存在：调用方（控制器）直接取 $login['message']
        if (!isset($data['message'])) {
            $data['message'] = '登录失败，请检查账号密码';
        }
        return $data;
    }

    protected function rsaEncrypt($str)
    {
        $pem = "-----BEGIN PUBLIC KEY-----\n"
            . wordwrap($this->publickey, 64, "\n", true)
            . "\n-----END PUBLIC KEY-----";

        $pubKey = openssl_pkey_get_public($pem);
        if ($pubKey === false || !openssl_public_encrypt($str, $encrypted, $pubKey)) {
            return array('code' => 0, 'message' => 'RSA 加密失败');
        }

        return base64_encode($encrypted);
    }


    /**
     * 统一 HTTP 请求入口（Guzzle 封装）
     *
     * @param string      $method    GET / POST
     * @param string      $url       完整 URL（用于日志/调试）
     * @param string      $urlpath   相对路径（Guzzle base_uri 之下）
     * @param array       $params    表单参数或查询参数
     * @param string|null $cookie    Cookie（默认用登录态）
     * @param array       $header    额外请求头
     * @param array       $json      JSON 请求体（POST）
     * @param array       $multipart  multipart 请求体（POST）
     * @return string 响应体
     */
    protected function curl(string $method = '', string $url = '', string $urlpath = '', array $params = [], ?string $cookie = null, array $header = [], array $json = [], array $multipart = [])
    {
        $client = new Client(array(
            'base_uri' => 'https://api.xiaoheihe.cn',
            'timeout' => 10,
        ));

        $options = array(
            'headers' => array_merge(array(
                'User-Agent' => 'XhhClient/1.0',
                'Cookie' => $cookie ?? $this->cookie,
            ), $header),
        );

        if ($method === 'POST') {
            if ($json) {
                $options['json'] = $json;
            } elseif ($multipart) {
                $options['multipart'] = $multipart;
            } else {
                $options['form_params'] = $params;
            }
        } else {
            $options['query'] = $params;
        }

        $response = $client->request($method, $urlpath, $options);
        return $response->getBody()->getContents();
    }
}
