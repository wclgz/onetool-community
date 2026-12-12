<?php

namespace mihoyo;

use GuzzleHttp\Client;

/**
 * 米游社（Mihoyo BBS）任务助手
 *
 * 负责米游社的登录态管理、极验获取、帖子浏览/点赞/分享等日常任务。
 * 所有接口均需带 DS 签名（get_ds / get_ds2 生成）与 Cookie。
 *
 * 主要接口：
 *   webapi.account.mihoyo.com   登录/极验
 *   bbs-api.mihoyo.com          帖子/任务/签到
 *   api-takumi.mihoyo.com       游戏角色绑定
 */
class Mihoyo
{
    /** @var int 登录态失效标记（1=失效，cron 据此走账号失效流程） */
    public $cookiezt = 0;


    /** @var string 登录 Cookie（ltoken/ltuid/cookie_token/... 拼接） */
    protected $cookie;


    /** @var string DS 签名用盐（web 端） */
    protected $mihoyobbs_Salt_web = 'xV8v4Qu54ZUKS1wG';


    /** @var string DS 签名用盐（客户端） */
    protected $mihoyobbs_Salt = 'TGD6CwELScm4tRBH';


    /** @var string DS 签名备用盐 */
    protected $mihoyobbs_Salt2 = 'fkO1VnofIRkuAK0C';


    /** @var string RSA 公钥（密码加密用） */
    protected $publickey = 'MIGfMA0GCSqGSIb3DQEBAQUAA4GNADCBiQKBgQDZgjVwAiKTjZ55nG+mW6r3TSU4'
        . 'ECvNYqDMIS/bhCj2QaH5GI/KZb2TBp+CBvUj9SLFnmJQ0kzHzHoGZCQ88VevCffF'
        . '7JePGF9cmKQqotlfTKbV4oxV5iLz7JSG6b/Vg7AXtrTolNtWsa8HiB0tI0YClYaQ'
        . 'lOXm4UxLeSxQwSFETwIDAQAB';


    /**
     * 初始化：把各登录字段拼成 Cookie
     *
     * @param array|null $cookies ltoken/ltuid/cookie_token/account_id/login_ticket/stuid/stoken
     */
    public function __construct($cookies = null)
    {
        $cookies = $cookies ?: array();
        $this->cookie = "ltoken=" . ($cookies['ltoken'] ?? '')
            . "; ltuid=" . ($cookies['ltuid'] ?? '')
            . "; cookie_token=" . ($cookies['cookie_token'] ?? '')
            . "; account_id=" . ($cookies['account_id'] ?? '')
            . "; login_ticket=" . ($cookies['login_ticket'] ?? '')
            . "; stuid=" . ($cookies['stuid'] ?? '')
            . "; stoken=" . ($cookies['stoken'] ?? '') . ";";
    }


    /**
     * 获取极验（滑动验证码）配置
     *
     * 登录/签到风控时调用，返回 mmt / gt / challenge 等参数。
     *
     * @return array 极验配置
     */
    public function getGeetest()
    {
        $milliseconds = microtime(true) * 1000;
        $timestamp = (int)$milliseconds;

        $url = 'https://webapi.account.mihoyo.com/Api/create_mmt?scene_type=1&now=' . $timestamp
            . '&reason=bbs.mihoyo.com';

        return $this->parseJson($this->get_curl($url));
    }


    /**
     * 密码 RSA 加密 + Base64
     *
     * @param string $password 明文密码
     * @return string Base64 密文
     */
    public function encrypted_password($password)
    {
        $pem = "-----BEGIN PUBLIC KEY-----\n"
            . wordwrap($this->publickey, 64, "\n", true)
            . "\n-----END PUBLIC KEY-----";

        $pubKey = openssl_pkey_get_public($pem);
        if ($pubKey === false || !openssl_public_encrypt($password, $encrypted, $pubKey)) {
            return '';
        }

        return base64_encode($encrypted);
    }


    /**
     * 首次登录（手机号 + 密码 + 短信验证码）
     *
     * @param array $data 登录表单
     * @return array 登录结果
     */
    public function first_login($data)
    {
        // 登录接口与参数组装（手机号 + RSA 加密密码）
        $url = 'https://passport-api-v4.mihoyo.com/account/ma-cn-passport/web/loginByPassword';
        $params = array(
            'account' => $data['account'] ?? '',
            'password' => $this->encrypted_password($data['password'] ?? ''),
        );
        return $this->parseJson($this->get_curl($url, http_build_query($params)));
    }


    /**
     * 二次登录（用首次登录拿到的 login_ticket 换 stoken）
     *
     * @param array $data 含 login_ticket / login_uid
     * @return array 登录结果
     */
    public function second_login($data)
    {
        $url = 'https://passport-api-v4.mihoyo.com/account/ma-cn-passport/web/loginByLoginTicket';
        return $this->parseJson($this->get_curl($url, http_build_query($data)));
    }


    /**
     * 查询账号下的游戏角色列表
     *
     * @param string $game_id 游戏业务 ID（如 hk4e_cn = 原神）
     * @return array 角色列表
     */
    public function get_account_list($game_id)
    {
        $url = 'https://api-takumi.mihoyo.com/binding/api/getUserGameRolesByCookie?game_biz=' . rawurlencode($game_id);
        return $this->parseJson($this->get_curl($url, 0, 0, $this->cookie));
    }


    /**
     * 原神每日签到
     *
     * 流程：取账号下原神角色 → 逐个调签到接口 → 汇总结果
     *
     * @return array 签到结果
     */
    public function genshin_sign()
    {
        $roles = $this->get_account_list('hk4e_cn');
        $list = $roles['data']['list'] ?? array();
        if (empty($list)) {
            return array('code' => 0, 'message' => '未获取到原神角色（可能未绑定或接口调整）');
        }
        $messages = array();
        $allOk = true;
        foreach ($list as $role) {
            $uid = $role['game_biz_uid'] ?? ($role['uid'] ?? '');
            $region = $role['region'] ?? '';
            if (empty($uid) || empty($region)) continue;
            // 签到接口（GET，带 DS 签名）
            $url = 'https://api-takumi-record.mihoyo.com/game_record/app/genshin/api/daily_sign?game_biz=hk4e_cn&uid=' . rawurlencode($uid) . '&region=' . rawurlencode($region);
            $res = $this->parseJson($this->get_curl($url, 0, 0, $this->cookie, 0, 0, 1));
            $code = $res['retcode'] ?? ($res['code'] ?? -1);
            if ($code == 0) {
                $messages[] = "UID {$uid} 签到成功";
            } elseif ($code == -5003) {
                $messages[] = "UID {$uid} 今日已签到";
            } else {
                $allOk = false;
                $messages[] = "UID {$uid} 签到失败：" . ($res['message'] ?? ('retcode=' . $code));
            }
        }
        return array(
            'code' => $allOk ? 1 : 0,
            'message' => implode('；', $messages),
        );
    }


    /**
     * 查询是否已签到
     *
     * @param string|null $region 服务器区域（如 cn_gf01）
     * @param string|null $uid    角色 UID
     * @return array 签到状态
     */
    public function is_sign($region = null, $uid = null)
    {
        // 首页签到信息接口（带 DS 签名）
        $url = 'https://api-takumi.mihoyo.com/event/luna/home?lang=zh-cn';
        return $this->parseJson($this->get_curl($url, 0, 0, $this->cookie, 0, 0, 1));
    }


    /**
     * 获取米游社任务列表
     *
     * @return array 任务列表
     */
    public function get_task_list()
    {
        $url = 'https://bbs-api.mihoyo.com/apihub/api/home/new?gids=2&page=1&page_size=20';
        return $this->parseJson($this->get_curl($url, 0, 0, $this->cookie, 0, 0, 1));
    }


    /**
     * 米游社每日任务总入口（看帖/点赞/分享）
     *
     * @return array 各任务结果
     */
    public function mihoyo_bbs_task()
    {
        $result = array();
        // 1. 取一个最新帖子
        $list = $this->get_task_list();
        $posts = $list['data']['list'] ?? array();
        if (empty($posts)) {
            return array('code' => 0, 'message' => '未获取到帖子列表');
        }
        $postId = $posts[0]['post']['post_id'] ?? 0;
        if ($postId) {
            $result['watch'] = $this->mihoyo_bbs_watch_post($postId);
            $result['like'] = $this->mihoyo_bss_like_post($postId);
            $result['share'] = $this->mihoyo_bbs_share_post($postId);
        }
        return $result;
    }


    /**
     * 米游社签到（社区版）
     *
     * @return array 签到结果
     */
    public function mihoyo_bbs_sign()
    {
        $url = 'https://bbs-api.mihoyo.com/apihub/app/api/signIn';
        return $this->parseJson($this->get_curl($url, http_build_query(array('gids' => 2)), 0, $this->cookie, 0, 0, 1));
    }


    /**
     * 获取帖子详情
     *
     * @param string $post_id 帖子 ID
     * @return array 帖子内容
     */
    public function mihoyo_bbs_get_post($post_id)
    {
        $url = 'https://bbs-api.mihoyo.com/community/api/post/detail?post_id=' . $post_id;
        return $this->parseJson($this->get_curl($url, 0, 0, $this->cookie, 0, 0, 1));
    }


    /**
     * 浏览帖子（阅读任务）
     *
     * @param string $post_id 帖子 ID
     * @return array
     */
    public function mihoyo_bbs_watch_post($post_id)
    {
        $url = 'https://bbs-api.mihoyo.com/apihub/api/reading/upload';
        $post = http_build_query(array('post_id' => $post_id));
        return $this->parseJson($this->get_curl($url, $post, 0, $this->cookie, 0, 0, 1));
    }


    /**
     * 点赞帖子
     *
     * @param string $post_id 帖子 ID
     * @return array
     */
    public function mihoyo_bss_like_post($post_id)
    {
        $url = 'https://bbs-api.mihoyo.com/apihub/api/upVote';
        $post = http_build_query(array('post_id' => $post_id, 'is_cancel' => 0));
        return $this->parseJson($this->get_curl($url, $post, 0, $this->cookie, 0, 0, 1));
    }


    /**
     * 分享帖子
     *
     * @param string $post_id 帖子 ID
     * @return array
     */
    public function mihoyo_bbs_share_post($post_id)
    {
        // 1. 取分享票据
        $confUrl = 'https://bbs-api.mihoyo.com/apihub/api/getShareConf?entity_id=' . rawurlencode($post_id) . '&entity_type=1';
        $conf = $this->parseJson($this->get_curl($confUrl, 0, 0, $this->cookie, 0, 0, 1));
        // 2. 提交分享完成上报（缺这一步分享任务不计入）
        $shareUrl = 'https://bbs-api.mihoyo.com/apihub/api/entityShare';
        $payload = http_build_query(array(
            'entity_id' => $post_id,
            'entity_type' => 1,
            'share_ticket' => $conf['data']['share_ticket'] ?? '',
        ));
        return $this->parseJson($this->get_curl($shareUrl, $payload, 0, $this->cookie, 0, 0, 1));
    }


    /**
     * 生成 DS 签名（web 端）
     *
     * 签名串：salt=<Salt_web>&t=<时间戳>&r=<随机6位>&b=<body>&q=<query>
     * 取 md5 后与时间戳、随机串拼成 "ts,rand,md5"。
     *
     * @param bool $web 是否 web 端盐
     * @return string DS 签名值
     */
    public function get_ds($web = false, $query = '', $body = '')
    {
        $salt = $web ? $this->mihoyobbs_Salt_web : $this->mihoyobbs_Salt;
        $timestamp = time();
        $random = $this->random_text(6);

        $sign = md5("salt={$salt}&t={$timestamp}&r={$random}&b={$body}&q={$query}");

        return $timestamp . ',' . $random . ',' . $sign;
    }


    /**
     * 生成随机字符串（取自 md5 片段）
     *
     * @param int $length 长度
     * @return string
     */
    public function random_text($length)
    {
        $str = md5(uniqid(mt_rand(), true));
        return substr($str, 5, $length);
    }


    /**
     * 统一 HTTP 请求入口
     *
     * 自动附加 DS 签名头、Cookie、Referer 与移动端 UA。
     *
     * @param string     $url       请求地址
     * @param mixed      $post      POST 数据（0/空 = GET）
     * @param int        $referer   是否带 Referer
     * @param string     $cookie    Cookie（默认登录态）
     * @param array      $header    额外请求头
     * @param int        $ua        UA 类型
     * @param int        $client    客户端类型
     * @return string 原始响应（含响应头）
     */
    public function get_curl($url, $post = 0, $referer = 0, $cookie = 0, $header = 0, $ua = 0, $client = 0)
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

        // DS 签名：web 端盐 + 时间戳 + 随机串
        // DS 与当前 URL 查询串、POST body 一致；不再签空值
        $query = parse_url($url, PHP_URL_QUERY) ?: '';
        $body = $post && is_string($post) ? $post : '';
        $ds = $this->get_ds(true, $query, $body);

        // 米游社 App 固定请求头
        $deviceName = 'x-rpc-device_name:ANDROID_12';
        $deviceModel = 'x-rpc-device_model:Mi 10';
        $refererHeader = 'Referer:https://app.mihoyo.com';
        $uaHeader = 'User-Agent:okhttp/4.8.0';

        $headers = array(
            'DS: ' . $ds,
            'x-rpc-client_type:4',
            'x-rpc-app_version:2.40.1',
            'Accept:application/json',
            $deviceName,
            $deviceModel,
            $refererHeader,
            $uaHeader,
        );

        // 调用方传入的额外请求头
        if ($header && is_array($header)) {
            $headers = array_merge($headers, $header);
        }

        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        curl_setopt($ch, CURLOPT_COOKIE, $cookie ?: $this->cookie);
        curl_setopt($ch, CURLOPT_REFERER, 'https://app.mihoyo.com/');
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Linux; Android 4.4.2; NoxW Build/KOT49H) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/30.0.0.0 Mobile Safari/537.36');
        curl_setopt($ch, CURLOPT_HEADER, 1);
        curl_setopt($ch, CURLOPT_ENCODING, 'gzip');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);

        if ($post) {
            curl_setopt($ch, CURLOPT_POST, 1);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
        }

        $response = curl_exec($ch);
        if ($response === false) {
            $error = curl_error($ch);
            curl_close($ch);
            return json_encode(array('code' => 0, 'message' => '网络请求失败：' . $error), JSON_UNESCAPED_UNICODE);
        }
        $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $headerText = substr($response, 0, $headerSize);
        $body = substr($response, $headerSize);
        curl_close($ch);

        return $body;
    }


    /**
     * 解析 JSON 响应
     *
     * @param string $raw 原始响应
     * @return array 解码结果（失败返回空数组）
     */
    private function parseJson($raw)
    {
        $data = json_decode($raw, true);
        return is_array($data) ? $data : array();
    }
}
