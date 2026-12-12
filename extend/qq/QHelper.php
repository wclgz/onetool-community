<?php

namespace qq;

/**
 * QQ 平台任务助手
 *
 * 覆盖 QQ 空间点赞（星赞）、发布说说（星说）、评论（星评）、
 * QQ 会员签到（星视频）等日常任务。
 *
 * 外部依赖：
 *   QQ 登录云端          地址由 sys.qq_login_api 配置（自建服务）
 *   h5.qzone.qq.com      QQ 空间 H5 接口
 *   ti.qq.com            QQ 打卡接口
 *   vip.video.qq.com     QQ 视频/会员任务接口
 *   qqmusic.html5.qq.com QQ 音乐接口
 *
 * 说明：登录走扫码（qrlogin），GTK 由 skey 按腾讯固定算法派生。
 */
class QHelper
{
    /** @var int 登录态失效标记（1=失效，cron 据此走账号失效流程） */
    public $cookiezt = 0;


    /** @var string QQ 号 */
    public $uin;


    /** @var string skey（登录态核心字段） */
    public $skey;


    /** @var string QQ 空间 p_skey / p_uin */
    public $qzone_pskey;


    /** @var string QQ 空间 p_skey / p_uin */
    public $kg_pskey;


    /** @var string QQ 空间 p_skey / p_uin */
    public $v_pskey;


    /** @var string QQ 空间 p_skey / p_uin */
    public $ti_pskey;


    /** @var string QQ 空间 Cookie */
    public $qzone_cookie;


    /** @var string QQ 空间 Cookie */
    public $kg_cookie;


    /** @var string QQ 空间 Cookie */
    public $v_cookie;


    /** @var string QQ 空间 Cookie */
    public $ti_cookie;


    /** @var string GTK（由 skey 派生的签名参数） */
    public $gtk;


    /** @var array 错误消息收集 */
    public $msg = array();


    /** @var array 运行配置 */
    protected $config;


    /**
     * 初始化：保存各登录态字段并派生 GTK
     *
     * @param array $cookie  登录态（uin/skey/qzone_pskey/kg_pskey/...）
     * @param array $config  任务配置
     */
    public function __construct($cookie = array(), $config = array())
    {
        $this->uin = $cookie['uin'] ?? null;
        $this->skey = $cookie['skey'] ?? null;
        $this->qzone_pskey = $cookie['qzone_pskey'] ?? null;
        $this->kg_pskey = $cookie['kg_pskey'] ?? null;
        $this->v_pskey = $cookie['v_pskey'] ?? null;
        $this->ti_pskey = $cookie['ti_pskey'] ?? null;

        $this->qzone_cookie = $cookie['qzone_cookie'] ?? null;
        $this->kg_cookie = $cookie['kg_cookie'] ?? null;
        $this->v_cookie = $cookie['v_cookie'] ?? null;
        $this->ti_cookie = $cookie['ti_cookie'] ?? null;

        $this->config = $config;

        // GTK 是 QQ 空间接口的必填签名参数
        if (!empty($cookie['skey'])) {
            $this->gtk = $this->getGTK($cookie['skey']);
        }
    }


    /**
     * 统一 HTTP 请求入口
     *
     * @param string     $url       请求地址
     * @param mixed      $post      POST 数据（0 = GET）
     * @param int        $referer   是否带 Referer
     * @param string     $cookie    Cookie
     * @param array      $header    额外请求头
     * @param int        $ua        UA 类型
     * @param int        $nobaody   是否丢弃响应体
     * @param int        $addheader 是否追加请求头
     * @return array|string 响应（默认返回 body/header/size 三元组）
     */
    public function get_curl($url, $post = 0, $referer = 1, $cookie = 0, $header = 0, $ua = 0, $nobaody = 0, $addheader = 0)
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        // skey/pskey 是登录凭证，必须校验证书
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_HEADER, 1);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);

        if ($post) {
            curl_setopt($ch, CURLOPT_POST, 1);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
        }
        $useCookie = $cookie ?: $this->getCookieForUrl($url);
        if ($useCookie) {
            curl_setopt($ch, CURLOPT_COOKIE, $useCookie);
        }
        if ($header && is_array($header)) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $header);
        }

        $response = curl_exec($ch);
        if ($response === false) {
            $error = curl_error($ch);
            curl_close($ch);
            return array('header' => '', 'body' => '', 'size' => 0, 'error' => $error);
        }
        $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);

        return array(
            'header' => substr($response, 0, $headerSize),
            'body' => substr($response, $headerSize),
            'size' => $headerSize,
        );
    }


    /**
     * 获取目标接口所需的登录 Cookie
     *
     * @param string $url 请求 URL
     * @return string
     */
    private function getCookieForUrl($url)
    {
        $host = strtolower(parse_url($url, PHP_URL_HOST) ?: '');
        $base = 'uin=' . ($this->uin ?? '') . '; skey=' . ($this->skey ?? '') . ';';
        // 每个域使用对应 pskey，不能混用
        if (str_contains($host, 'vip.video.qq.com')) return $this->v_cookie ?: ($base . 'pskey=' . ($this->v_pskey ?? '') . ';');
        return $this->qzone_cookie ?: ($base . 'pskey=' . ($this->qzone_pskey ?? '') . ';');
    }

    /**
     * 拉取 QQ 空间"我的动态"列表
     *
     * @param string $do  动作
     * @param int    $time 时间过滤
     * @return array
     */
    public function getnew($do = '', $time = 0)
    {
        $token = $this->getToken();
        $url = 'https://h5.qzone.qq.com/webapp/json/mqzone_feeds/getActiveFeeds?qzonetoken=' . $token;
        return $this->parseJson($this->get_curl($url)['body']);
    }


    /**
     * 星赞任务：获取好友动态并逐条点赞
     *
     * @param int   $do     点赞条数上限（默认 1）
     * @param array $forbid 排除的 QQ 号
     * @param int   $sleep  每次间隔秒数
     * @return array
     */
    public function like($do = 1, $forbid = array(), $sleep = 0)
    {
        $feeds = $this->getnew();
        if (empty($feeds['data']['feeds'])) {
            return array('code' => 0, 'message' => '未获取到动态列表');
        }
        $liked = 0;
        $messages = array();
        foreach ($feeds['data']['feeds'] as $feed) {
            if ($liked >= $do) break;
            $uin = $feed['uin'] ?? '';
            $appid = $feed['appid'] ?? '';
            $unikey = $feed['key'] ?? '';
            $curkey = $feed['curkey'] ?? '';
            if (in_array($uin, (array)$forbid)) continue;
            if (empty($unikey)) continue;
            $res = $this->cplike($uin, $appid, $unikey, $curkey);
            if (isset($res['code']) && $res['code'] == 0) {
                $liked++;
                $messages[] = '赞了 ' . ($feed['nickname'] ?? $uin);
            } else {
                $messages[] = '点赞失败：' . ($res['message'] ?? '未知错误');
            }
            if ($sleep > 0) sleep($sleep);
        }
        return array(
            'code' => $liked > 0 ? 1 : 0,
            'message' => $liked > 0 ? ('点赞成功 ' . $liked . ' 条：' . implode('，', $messages)) : implode('，', $messages),
        );
    }


    /**
     * 客户端点赞（internal_dolike_app）
     *
     * @param string $uin     QQ 号
     * @param string $appid   应用 ID
     * @param string $unikey  说说唯一键
     * @param string $curkey  当前键
     * @return array
     */
    public function cplike($uin, $appid, $unikey, $curkey)
    {
        $token = $this->getToken();
        if ($token === '') return array('code' => 0, 'message' => '登录态不完整，缺少 qzonetoken');
        $params = array(
            'uin' => $uin,
            'appid' => $appid,
            'unikey' => $unikey,
            'curkey' => $curkey,
            'g_tk' => $this->gtk,
        );
        $url = 'https://h5.qzone.qq.com/proxy/domain/w.qzone.qq.com/cgi-bin/likes/internal_dolike_app?qzonetoken=' . urlencode($token);
        return $this->parseJson($this->get_curl($url, http_build_query($params))['body']);
    }


    /**
     * 星说任务：发布一条文字说说
     *
     * @param string $content 说说内容（默认随机祝福语）
     * @return array
     */
    public function shuo($content = '')
    {
        if ($content === '') {
            $contents = array('今天也是元气满满的一天！', '生活明朗，万物可爱。', '愿你所有努力都不被辜负。');
            $content = $contents[array_rand($contents)];
        }
        $token = $this->getToken();
        $url = 'https://h5.qzone.qq.com/webapp/json/addOrUpdateMessage?qzonetoken=' . $token;
        $params = array(
            'con' => $content,
            'richval' => '',
            'who' => '1',
            'feedsType' => '1',
            'source' => '1',
            'sync' => '1',
        );
        $res = $this->parseJson($this->get_curl($url, http_build_query($params))['body']);
        if (isset($res['code']) && $res['code'] == 0) {
            return array('code' => 1, 'message' => '说说发布成功：' . $content);
        }
        return array('code' => 0, 'message' => '说说发布失败：' . ($res['message'] ?? '未知错误'));
    }


    /**
     * 星评任务：给好友动态发表评论
     *
     * @param string $content 评论内容（默认随机）
     * @return array
     */
    public function reply($content = '')
    {
        if ($content === '') {
            $contents = array('写得真好，点赞支持！', '路过围观，说的有道理。', '感谢分享，收藏了。');
            $content = $contents[array_rand($contents)];
        }
        // 取一条好友动态
        $feeds = $this->getnew();
        if (empty($feeds['data']['feeds'])) {
            return array('code' => 0, 'message' => '未获取到动态列表');
        }
        $feed = $feeds['data']['feeds'][0];
        $token = $this->getToken();
        $url = 'https://h5.qzone.qq.com/webapp/json/addReply?qzonetoken=' . $token;
        $params = array(
            'uin' => $feed['uin'] ?? '',
            'appid' => $feed['appid'] ?? '',
            'unikey' => $feed['key'] ?? '',
            'curkey' => $feed['curkey'] ?? '',
            'content' => $content,
            'richval' => '',
            'private' => '0',
            'feedsType' => '1',
        );
        $res = $this->parseJson($this->get_curl($url, http_build_query($params))['body']);
        if (isset($res['code']) && $res['code'] == 0) {
            return array('code' => 1, 'message' => '评论成功：' . $content);
        }
        return array('code' => 0, 'message' => '评论失败：' . ($res['message'] ?? '未知错误'));
    }


    /**
     * QQ 会员签到
     *
     * @return array
     */
    public function vsign()
    {
        $url = 'https://vip.video.qq.com/fcgi-bin/comm_cgi?name=hierarchical_task_system&cmd=2&_=' . time();
        return $this->parseJson($this->get_curl($url)['body']);
    }


    /**
     * 取 qzonetoken（QQ 空间接口凭证）
     *
     * @return string
     */
    public function getToken()
    {
        // qzonetoken 由登录时下发的 cookie 派生，这里直接取配置
        return $this->config['qzonetoken'] ?? ($this->qzone_pskey ? $this->getGTK($this->qzone_pskey) : '');
    }


    /**
     * 生成 GTK（腾讯固定算法：skey 逐字符哈希累乘）
     *
     * 算法：hash = 5381; for each char: hash += (hash << 5) + ord(char)
     *       最后 hash & 0x7fffffff
     *
     * @param string $skey 登录 skey
     * @return string 十进制 GTK
     */
    public function getGTK($skey)
    {
        $hash = 5381;
        $len = strlen($skey);
        for ($i = 0; $i < $len; $i++) {
            $hash += ($hash << 5) + ord($skey[$i]);
        }
        return (string)($hash & 0x7fffffff);
    }


    /**
     * 账号密码登录（走云端中转，已失效）
     *
     * @param string     $uin       QQ 号
     * @param string     $pwd       密码
     * @param string     $area      区号
     * @param string|null $sms_code 短信验证码
     * @return array
     */
    public function qqlogin($uin, $pwd, $area, $sms_code = null)
    {
        // 登录云端（自建服务后配置 sys.qq_login_api）
        $api = config('sys.qq_login_api') ?: '';
        $params = array(
            'url' => $_SERVER['HTTP_HOST'] ?? '',
            'key' => config('sys.login_system_key'),
            'do' => 'login',
            'uin' => $uin,
            'pwd' => $pwd,
            'area' => $area,
            'sms_code' => $sms_code,
        );
        $response = $this->postJson($api, $params);
        return $this->formatLoginResult($response);
    }


    /**
     * 发送短信验证码
     *
     * @param string $uin  QQ 号
     * @param string $pwd  密码
     * @param string $area 区号
     * @return array
     */
    public function send_sms_code($uin, $pwd, $area)
    {
        $api = config('sys.qq_login_api') ?: '';
        $params = array(
            'url' => $_SERVER['HTTP_HOST'] ?? '',
            'key' => config('sys.login_system_key'),
            'do' => 'smscode',
            'uin' => $uin,
            'pwd' => $pwd,
            'area' => $area,
        );
        $response = $this->postJson($api, $params);
        return $this->formatLoginResult($response);
    }


    /**
     * 验证码登录
     *
     * @param string $uin    QQ 号
     * @param string $pwd    密码
     * @param string $area   区号
     * @param string $ticket 验证票据
     * @return array
     */
    public function dovc($uin, $pwd, $area, $ticket)
    {
        $api = config('sys.qq_login_api') ?: '';
        $params = array(
            'url' => $_SERVER['HTTP_HOST'] ?? '',
            'key' => config('sys.login_system_key'),
            'do' => 'dovc',
            'uin' => $uin,
            'pwd' => $pwd,
            'area' => $area,
            'ticket' => $ticket,
        );
        $response = $this->postJson($api, $params);
        return $this->formatLoginResult($response);
    }


    /**
     * 获取登录二维码
     *
     * @param string $uin  QQ 号
     * @param string $area 区号
     * @return array
     */
    public function getqrpic($uin, $area)
    {
        $api = config('sys.qq_qrcode_api') ?: '';
        $params = array(
            'url' => $_SERVER['HTTP_HOST'] ?? '',
            'key' => config('sys.login_system_key'),
            'do' => 'getqrpic',
            'uin' => $uin,
            'area' => $area,
        );
        $response = $this->postJson($api, $params);
        return $this->formatLoginResult($response);
    }


    /**
     * 扫码登录轮询
     *
     * @param string $uin  QQ 号
     * @param string $area 区号
     * @return array
     */
    public function qrlogin($uin, $area)
    {
        $api = config('sys.qq_login_api') ?: '';
        $params = array(
            'url' => $_SERVER['HTTP_HOST'] ?? '',
            'key' => config('sys.login_system_key'),
            'do' => 'qrlogin',
            'uin' => $uin,
            'area' => $area,
        );
        $response = $this->postJson($api, $params);
        return $this->formatLoginResult($response);
    }


    /**
     * POST JSON 到自建登录云端
     *
     * @param string $api    云端地址
     * @param array  $params 参数
     * @return array 解码后的响应
     */
    private function postJson($api, $params)
    {
        if ($api === '' || !preg_match('#^https://#i', $api)) {
            return array('code' => 0, 'message' => 'QQ 登录云端未配置或未使用 HTTPS，拒绝发送账号凭据');
        }
        $raw = get_curl($api, http_build_query($params), 1);
        $data = json_decode($raw, true);
        return is_array($data) ? $data : array();
    }


    /**
     * 统一登录结果格式
     *
     * 云端返回 saveOK=0 表示成功，cookies 里带各 pskey；
     * 这里转换成前台统一的 code/message/data 结构。
     *
     * @param array $response 云端原始响应
     * @return array
     */
    private function formatLoginResult($response)
    {
        if (!isset($response['saveOK']) || $response['saveOK'] != 0) {
            // 保留云端返回的原始信息（如"云端未配置"），不要统一伪装成账号密码错误
            return array(
                'code' => 0,
                'message' => $response['message'] ?? ($response['msg'] ?? '登录失败，请检查账号密码'),
            );
        }

        $cookies = $response['cookies'] ?? array();
        return array(
            'code' => 200,
            'message' => '登录成功',
            'data' => array(
                'uin' => $response['uin'] ?? '',
                'skey' => $cookies['skey'] ?? '',
                'qzone_pskey' => $cookies['qzone_pskey'] ?? '',
                'kg_pskey' => $cookies['kg_pskey'] ?? '',
                'v_pskey' => $cookies['v_pskey'] ?? '',
                'ti_pskey' => $cookies['ti_pskey'] ?? '',
                'nickname' => $response['nickname'] ?? '',
            ),
        );
    }


    /**
     * 解析 JSON 响应
     *
     * @param string $raw
     * @return array
     */
    private function parseJson($raw)
    {
        $data = json_decode($raw, true);
        return is_array($data) ? $data : array();
    }
}
