<?php
namespace bilibili;

use bilibili\Curl;

class Bilibili
{
    public $mid;
    public $mid_md5;
    public $token;
    public $csrf;
    public $access_key;
    public $cookie;
    public $config;

    public function __construct($mid = null, $mid_md5 = null, $token = null, $csrf = null, $access_key = null, $config = [])
    {
        $this->mid = $mid;
        $this->mid_md5 = $mid_md5;
        $this->token = $token;
        $this->csrf = $csrf;
        $this->access_key = $access_key;
        $this->config = $config;
        $this->cookie = '';
        if ($mid && $mid_md5 && $token && $csrf) {
            $this->cookie = "DedeUserID={$mid}; DedeUserID__ckMd5={$mid_md5}; SESSDATA=" . urldecode($token) . "; bili_jct={$csrf};";
            if (!empty($config['buvid3'])) {
                $this->cookie .= " buvid3=" . $config['buvid3'] . ";";
            }
        }
    }


    /** 获取登录二维码 */
    public function getQrimg()
    {
        $url = 'https://passport.bilibili.com/x/passport-login/web/qrcode/generate';
        $ret = Curl::get('pc', $url, array('source' => 'main-fe-header'), '', array());
        $body = json_decode($ret['body'], true);
        if (!empty($body['data']['url']) && !empty($body['data']['qrcode_key'])) {
            return array(
                'url' => $body['data']['url'],
                'oauthKey' => $body['data']['qrcode_key'],
            );
        }
        return array('url' => '', 'oauthKey' => '');
    }


    /** 轮询二维码扫码结果 */
    public function qrLogin($key)
    {
        $url = 'https://passport.bilibili.com/x/passport-login/web/qrcode/poll?qrcode_key=' . urlencode($key);
        $ret = Curl::get('pc', $url, array(), '', array());
        $body = json_decode($ret['body'], true);
        $inner = isset($body['data']) && is_array($body['data']) ? $body['data'] : array();
        $innerCode = $inner['code'] ?? $body['code'] ?? null;
        if ($innerCode == 0 && !empty($inner['url'])) {
            // 扫码已确认，从 url 换取登录 cookie
            try {
                $cookie = self::getLoginCookie($inner['url']);
                // 兼容：登录凭证可能在 url 参数中
                if (strpos($cookie, 'SESSDATA') === false && strpos($inner['url'], 'SESSDATA') !== false) {
                    $cookie = urldecode($inner['url']);
                }
                if ($cookie) {
                    preg_match('/SESSDATA=(.*?);/', $cookie, $token);
                    preg_match('/DedeUserID=(.*?);/', $cookie, $mid);
                    preg_match('/DedeUserID__ckMd5=(.*?);/', $cookie, $mid_md5);
                    preg_match('/bili_jct=(.*?);/', $cookie, $csrf);
                    if (empty($mid[1]) && strpos($cookie, 'DedeUserID=') !== false) {
                        preg_match('/DedeUserID=([^;&]+)/', $cookie, $mid);
                    }
                    if (empty($token[1]) || empty($mid[1]) || empty($csrf[1])) {
                        return array('code' => 0, 'message' => '登录凭证不完整，请重试');
                    }
                    return array('code' => 1, 'message' => '登录成功', 'data' => array(
                        'cookie' => $cookie,
                        'mid' => $mid[1] ?? '',
                        'token' => $token[1] ?? '',
                        'csrf' => $csrf[1] ?? '',
                        'mid_md5' => $mid_md5[1] ?? '',
                        'access_key' => '',
                    ));
                }
                return array('code' => 0, 'message' => '获取登录凭证失败');
            } catch (\Throwable $e) {
                return array('code' => 0, 'message' => '获取登录凭证异常：' . $e->getMessage());
            }
        }
        if ($innerCode == 86101) {
            return array('code' => 0, 'message' => '等待扫码中');
        }
        if ($innerCode == 86090) {
            return array('code' => 0, 'message' => '已扫码，请在手机上确认');
        }
        if ($innerCode == 86038) {
            return array('code' => 0, 'message' => '二维码已失效');
        }
        return array('code' => 0, 'message' => $inner['message'] ?? $body['message'] ?? '未知状态');
    }


    /** 获取登录用户信息 */
    public function login_info()
    {
        $url = 'https://api.bilibili.com/x/web-interface/nav';
        $ret = Curl::get('pc', $url, array(), $this->cookie, array());
        return $ret;
    }


    /** 获取扫码确认后的登录 Cookie（手动跟随重定向，收集每一跳的 Set-Cookie） */
    private static function getLoginCookie($url)
    {
        $jar = new \GuzzleHttp\Cookie\CookieJar();
        $client = new \GuzzleHttp\Client(array(
            // 登录凭证传输必须校验证书
            'verify' => true,
            'allow_redirects' => array('max' => 10, 'track_redirects' => true),
            'http_errors' => false,
            'cookies' => $jar,
        ));
        $cookies = array();
        try {
            $response = $client->get($url, array(
                'headers' => array(
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/95.0.4638.69 Safari/537.36 Edg/95.0.1020.53',
                    'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                    'Accept-Language' => 'zh-CN,zh;q=0.9',
                    'Referer' => 'https://www.bilibili.com/',
                ),
            ));
            foreach ($jar->toArray() as $c) {
                $line = $c['Name'] . '=' . $c['Value'];
                if ($c['Name'] != '' && stripos($line, 'deleted') === false) {
                    $cookies[$c['Name']] = $line;
                }
            }
        } catch (\Throwable $e) {
            // 登录失败不记录（避免凭证泄露）
        }
        $result = implode('; ', array_values($cookies));
        return $result == '' ? $result : $result . ';';
    }

    /**
     * 从响应头解析 Cookie
     *
     * @param mixed $header        请求头
     *
     * @return mixed
     */
    private static function parseCookie($header)
    {
        preg_match_all('/Set-Cookie:\s*([^;]+)/i', $header, $m);
        $parts = array();
        foreach ($m[1] as $c) {
            $c = trim($c);
            if ($c == '' || stripos($c, 'deleted') !== false) {
                continue;
            }
            $parts[] = $c;
        }
        $result = implode('; ', $parts);
        return $result == '' ? $result : $result . ';';
    }


    /**
     * 直播心跳礼物
     *
     * @return mixed
     */
    public function gift_heart()
    {
        try {
            $url = 'https://api.live.bilibili.com/gift/v2/live/heartbeat';
            $ret = Curl::get('pc', $url, array(), $this->cookie, array());
            $body = json_decode($ret['body'], true);
            if (($body['code'] ?? -1) == 0) {
                return array('code' => 1, 'message' => '直播心跳礼物成功');
            }
            return array('code' => 0, 'message' => '直播心跳礼物失败：' . ($body['message'] ?? ''));
        } catch (\Throwable $e) {
            return array('code' => 0, 'message' => '直播心跳礼物异常：' . $e->getMessage());
        }
    }

    /**
     * 查询直播每日任务状态
     *
     * @return mixed
     */
    public function check_daily()
    {
        try {
            $url = 'https://api.live.bilibili.com/xlive/web-ucenter/v1/sign/GetSignInfo';
            $ret = Curl::get('pc', $url, array(), $this->cookie, array());
            return json_decode($ret['body'], true);
        } catch (\Throwable $e) {
            return array('code' => 0, 'message' => '获取直播任务失败');
        }
    }


    /**
     * 直播每日签到
     *
     * @param array $sign_info GetSignInfo 返回的签到信息
     * @return array
     */
    public function sign_info($sign_info)
    {
        try {
            $url = 'https://api.live.bilibili.com/xlive/web-ucenter/v1/sign/DoSign';
            $ret = Curl::get('pc', $url, array(), $this->cookie, array());
            $body = json_decode($ret['body'], true);
            if (($body['code'] ?? -1) == 0) {
                return array('code' => 1, 'message' => '直播签到成功');
            }
            return array('code' => 0, 'message' => '直播签到失败：' . ($body['message'] ?? ''));
        } catch (\Throwable $e) {
            return array('code' => 0, 'message' => '直播签到异常');
        }
    }

    /**
     * PC 端银瓜子换硬币
     *
     * @return mixed
     */
    public function pcSilver2coin()
    {
        try {
            $url = 'https://api.live.bilibili.com/pay/v1/Exchange/silver2coin';
            $ret = Curl::post('pc', $url, array('csrf' => $this->csrf), $this->cookie, array());
            $body = json_decode($ret['body'], true);
            if (($body['code'] ?? -1) == 0) {
                return array('code' => 1, 'message' => 'PC端银瓜子换硬币成功');
            }
            return array('code' => 0, 'message' => 'PC端银瓜子换硬币失败：' . ($body['message'] ?? ''));
        } catch (\Throwable $e) {
            return array('code' => 0, 'message' => 'PC端银瓜子换硬币异常');
        }
    }

    /**
     * APP 端银瓜子换硬币
     *
     * @return mixed
     */
    public function appSilver2coin()
    {
        try {
            $url = 'https://api.live.bilibili.com/AppExchange/silver2coin';
            $ret = Curl::post('pc', $url, array('csrf' => $this->csrf), $this->cookie, array());
            $body = json_decode($ret['body'], true);
            if (($body['code'] ?? -1) == 0) {
                return array('code' => 1, 'message' => 'APP端银瓜子换硬币成功');
            }
            return array('code' => 0, 'message' => 'APP端银瓜子换硬币失败：' . ($body['message'] ?? ''));
        } catch (\Throwable $e) {
            return array('code' => 0, 'message' => 'APP端银瓜子换硬币异常');
        }
    }

    /**
     * 获取友爱社列表
     *
     * @return mixed
     */
    public function getGroupList()
    {
        try {
            $url = 'https://api.bilibili.com/x/web-interface/groups/list';
            $ret = Curl::get('pc', $url, array(), $this->cookie, array());
            $body = json_decode($ret['body'], true);
            if (($body['code'] ?? -1) == 0 && !empty($body['data'])) {
                return array('code' => 1, 'data' => $body['data']);
            }
            return array('code' => 0, 'message' => '获取友爱社列表失败');
        } catch (\Throwable $e) {
            return array('code' => 0, 'message' => '获取友爱社列表异常');
        }
    }

    /**
     * 友爱社签到
     *
     * @param mixed $group         友爱社信息
     *
     * @return mixed
     */
    public function signInGroup($group)
    {
        $gid = is_array($group) ? ($group['group_id'] ?? 0) : $group;
        try {
            $url = 'https://api.bilibili.com/x/web-interface/groups/sign';
            $ret = Curl::post('pc', $url, array('group_id' => $gid, 'csrf' => $this->csrf), $this->cookie, array());
            $body = json_decode($ret['body'], true);
            if (($body['code'] ?? -1) == 0) {
                return array('code' => 1, 'message' => '友爱社签到成功');
            }
            return array('code' => 0, 'message' => '友爱社签到失败：' . ($body['message'] ?? ''));
        } catch (\Throwable $e) {
            return array('code' => 0, 'message' => '友爱社签到异常');
        }
    }


    /**
     * 查询今日投币获得的经验
     *
     * 用于确认投币是否真正入账（B 站风控时接口返回验证页，但投币可能已成功）。
     *
     * @return int 今日投币经验（0 表示无或查询失败）
     */
    public function getTodayCoinExp()
    {
        try {
            $ret = Curl::get('pc', 'https://api.bilibili.com/x/web-interface/coin/today/exp', array(), $this->cookie, array());
            $body = json_decode($ret['body'], true);
            return isset($body['data']) ? (int)$body['data'] : 0;
        } catch (\Throwable $e) {
            return 0;
        }
    }


    /**
     * 密码加密（md5，B 站官方算法）
     *
     * @param mixed $password      密码
     *
     * @return mixed
     */
    public function encrypted_password($password = null)
    {
        return md5($password);
    }

    /**
     * 获取极验配置
     *
     * @return mixed
     */
    public function geetest()
    {
        $cfg = $this->getGeetestConfig();
        if ($cfg) {
            return array('code' => 1, 'message' => '获取成功', 'data' => $cfg);
        }
        return array('code' => 0, 'message' => '获取极验失败');
    }

    /**
     * 登录
     *
     * @param mixed $data          数据数组
     *
     * @return mixed
     */
    public function login($data = [])
    {
        return array('code' => 0, 'message' => '请使用扫码登录');
    }

    /**
     * 发送短信验证码
     *
     * @param mixed $phone         手机号
     * @param mixed $cid           视频 cid
     * @param mixed $validate 
     * @param mixed $token         登录 token
     * @param mixed $seccode  
     * @param mixed $challenge
     *
     * @return mixed
     */
    public function sendSms(string $phone, string $cid = '86', string $validate = '', string $token = '', string $seccode = '', string $challenge = '')
    {
        $url = 'https://passport.bilibili.com/x/passport-login/web/sms/send';
        $payload = array(
            'cid' => $cid,
            'tel' => $phone,
            'source' => 'main-fe-header',
        );
        if ($validate != '') {
            $payload['validate'] = $validate;
            $payload['token'] = $token;
            $payload['seccode'] = $seccode;
            $payload['challenge'] = $challenge;
        }
        $ret = Curl::post('pc', $url, $payload, '', array());
        $body = json_decode($ret['body'], true);
        if (isset($body['code']) && $body['code'] == 0 && !empty($body['data']['captcha_key'])) {
            return array('code' => 1, 'message' => '验证码发送成功', 'data' => array('captcha_key' => $body['data']['captcha_key']));
        }
        // 需要极验验证码：先获取极验配置
        $captcha = $this->getGeetestConfig();
        if ($captcha) {
            return array('code' => -1, 'message' => $body['message'] ?? '请完成验证码', 'data' => $captcha);
        }
        return array('code' => 0, 'message' => $body['message'] ?? '发送失败');
    }


    /** 获取 B 站极验配置 */
    public function getGeetestConfig()
    {
        try {
            $url = 'https://passport.bilibili.com/x/passport-login/captcha?source=main-fe-header';
            $ret = Curl::get('pc', $url, array(), '', array());
            $body = json_decode($ret['body'], true);
            if (isset($body['code']) && $body['code'] == 0 && !empty($body['data'])) {
                return array(
                    'gee_gt' => $body['data']['geetest']['gt'] ?? '',
                    'gee_challenge' => $body['data']['geetest']['challenge'] ?? '',
                    'recaptcha_token' => $body['data']['token'] ?? '',
                );
            }
        } catch (\Throwable $e) {
        }
        return null;
    }

    /**
     * 短信验证码登录
     *
     * @param mixed $captcha_key
     * @param mixed $cid           视频 cid
     * @param mixed $phone         手机号
     * @param mixed $code          编码/返回码
     *
     * @return mixed
     */
    public function smsLogin(string $captcha_key, string $cid = '86', string $phone = '', string $code = '')
    {
        $url = 'https://passport.bilibili.com/x/passport-login/web/login/sms';
        $payload = array(
            'cid' => $cid,
            'tel' => $phone,
            'code' => $code,
            'source' => 'main-fe-header',
            'captcha_key' => $captcha_key,
            'keep' => 'true',
            'go_url' => '',
        );
        $ret = Curl::post('pc', $url, $payload, '', array());
        $cookie = self::parseCookie($ret['header']);
        $body = json_decode($ret['body'], true);
        if ($cookie && strpos($cookie, 'SESSDATA') !== false) {
            preg_match('/SESSDATA=(.*?);/', $cookie, $token);
            preg_match('/DedeUserID=(.*?);/', $cookie, $mid);
            preg_match('/DedeUserID__ckMd5=(.*?);/', $cookie, $mid_md5);
            preg_match('/bili_jct=(.*?);/', $cookie, $csrf);
            return array('code' => 1, 'message' => '登录成功', 'data' => array(
                'cookie' => array(
                    'mid' => $mid[1] ?? '',
                    'token' => $token[1] ?? '',
                    'csrf' => $csrf[1] ?? '',
                    'mid_md5' => $mid_md5[1] ?? '',
                ),
                'access_key' => '',
            ));
        }
        return array('code' => 0, 'message' => $body['message'] ?? '登录失败');
    }


    private static $mixinKeyEncTab = array(46,47,18,2,53,8,23,32,15,50,10,31,58,3,45,35,27,43,5,49,33,9,42,19,29,28,14,39,12,38,41,13,37,48,7,16,24,55,40,61,26,17,0,1,60,51,30,4,22,25,54,21,56,59,6,63,57,62,11,36,20,34,44,52);


    /** 获取 WBI 签名密钥 */
    private function getWbiKeys()
    {
        try {
            $ret = Curl::get('pc', 'https://api.bilibili.com/x/web-interface/nav', array(), $this->cookie, array());
            $body = json_decode($ret['body'], true);
            $img = $body['data']['wbi_img']['img_url'] ?? '';
            $sub = $body['data']['wbi_img']['sub_url'] ?? '';
            $imgKey = substr(basename((string)$img), 0, strpos(basename((string)$img), '.') ?: 0);
            $subKey = substr(basename((string)$sub), 0, strpos(basename((string)$sub), '.') ?: 0);
            if (strlen($imgKey) === 32 && strlen($subKey) === 32) {
                return array('img_key' => $imgKey, 'sub_key' => $subKey);
            }
        } catch (\Throwable $e) {
        }
        return null;
    }


    /** WBI 参数签名 */
    private function wbiSign(array $params)
    {
        $keys = $this->getWbiKeys();
        if (!$keys) return $params;
        $mixinKey = '';
        $raw = $keys['img_key'] . $keys['sub_key'];
        foreach (self::$mixinKeyEncTab as $idx) {
            $mixinKey .= $raw[$idx];
        }
        $mixinKey = substr($mixinKey, 0, 32);
        $params['wts'] = time();
        ksort($params);
        $query = http_build_query($params);
        $params['w_rid'] = md5(urldecode($query) . $mixinKey);
        return $params;
    }


    /** 获取一个热门视频的 aid/cid/bvid */
    public function getPopularVideo()
    {
        // 依次尝试热门接口：ranking 被风控时回退 popular（B 站对带 Origin 的 ranking 偶发 -352）
        $endpoints = array(
            'https://api.bilibili.com/x/web-interface/popular?ps=20&pn=1',
            'https://api.bilibili.com/x/web-interface/ranking/v2?rid=0&type=all',
        );
        foreach ($endpoints as $url) {
            try {
                // 不带 Referer/Origin：这两个头会触发 ranking 的风控校验
                $ret = Curl::get('other', $url, array(), '', array());
                $body = json_decode($ret['body'], true);
                $list = $body['data']['list'] ?? array();
                if ($list) {
                    $v = $list[array_rand($list)];
                    if (!empty($v['aid']) && !empty($v['cid'])) {
                        return array('aid' => $v['aid'], 'bvid' => $v['bvid'] ?? '', 'cid' => $v['cid'], 'title' => $v['title'] ?? '');
                    }
                }
            } catch (\Throwable $e) {
            }
        }
        return null;
    }


    /** 观看视频任务 */
    public function watchAid()
    {
        $video = $this->getPopularVideo();
        if (!$video) {
            return array('code' => 0, 'message' => '获取视频失败');
        }
        // 有效观看需要播放时长 >= 15 秒（B 站才计经验）
        $playSeconds = 15;
        $startTs = time() - $playSeconds;
        $params = $this->wbiSign(array(
            'aid' => $video['aid'],
            'cid' => $video['cid'],
            'mid' => $this->mid,
            'csrf' => $this->csrf,
            'played_time' => $playSeconds,
            'realtime' => $playSeconds,
            'start_ts' => $startTs,
            'type' => 3,
            'dt' => 2,
            'play_type' => 1,
            'sub_type' => 1,
        ));
        $ret = Curl::post('pc', 'https://api.bilibili.com/x/click-interface/web/heartbeat', $params, $this->cookie, array());
        $body = json_decode($ret['body'], true);
        // 风控时 B 站返回 HTML 验证页，json_decode 得 null，明确提示
        if (!is_array($body)) {
            return array('code' => 0, 'message' => '观看视频失败：账号异常或被风控（返回验证页）');
        }
        if (($body['code'] ?? -1) == 0) {
            return array('code' => 1, 'message' => '观看视频成功：' . $video['title']);
        }
        return array('code' => 0, 'message' => '观看视频失败：' . ($body['message'] ?? ''));
    }


    /** 分享视频任务 */
    public function shareAid()
    {
        $video = $this->getPopularVideo();
        if (!$video) {
            return array('code' => 0, 'message' => '获取视频失败');
        }
        $params = $this->wbiSign(array(
            'aid' => $video['aid'],
            'csrf' => $this->csrf,
            'jsonp' => 'jsonp',
        ));
        $ret = Curl::post('pc', 'https://api.bilibili.com/x/web-interface/share/add', $params, $this->cookie, array());
        $body = json_decode($ret['body'], true);
        if (!is_array($body)) {
            return array('code' => 0, 'message' => '分享视频失败：账号异常或被风控（返回验证页）');
        }
        if (($body['code'] ?? -1) == 0) {
            return array('code' => 1, 'message' => '分享视频成功：' . $video['title']);
        }
        // 71000 = 今日已分享过（任务已完成，不算失败）
        if (($body['code'] ?? 0) == 71000) {
            return array('code' => 1, 'message' => '今日分享任务已完成');
        }
        return array('code' => 0, 'message' => '分享视频失败：' . ($body['message'] ?? '') . ' [' . json_encode($body, JSON_UNESCAPED_UNICODE) . ']');
    }


    /** 投币任务 */
    public function coinAdd()
    {
        $video = $this->getPopularVideo();
        if (!$video) {
            return array('code' => 0, 'message' => '获取视频失败');
        }
        $params = $this->wbiSign(array(
            'aid' => $video['aid'],
            'multiply' => 1,
            'select_like' => 1,
            'cross_domain' => 'true',
            'csrf' => $this->csrf,
        ));
        // 投币前先记录今日投币经验，用于事后确认是否入账
        $expBefore = $this->getTodayCoinExp();
        $ret = Curl::post('pc', 'https://api.bilibili.com/x/web-interface/coin/add', $params, $this->cookie, array());
        $body = json_decode($ret['body'], true);
        if (!is_array($body)) {
            // 风控返回验证页时，投币可能已成功：用经验增量做最终判据
            $expAfter = $this->getTodayCoinExp();
            if ($expAfter > $expBefore) {
                return array('code' => 1, 'message' => '投币成功：' . $video['title'] . '（经验 +' . ($expAfter - $expBefore) . '，接口返回验证页但已入账）');
            }
            return array('code' => 0, 'message' => '投币失败：账号异常或被风控（返回验证页），请稍后再试或更换账号');
        }
        if (($body['code'] ?? -1) == 0) {
            return array('code' => 1, 'message' => '投币成功：' . $video['title']);
        }
        return array('code' => 0, 'message' => '投币失败：' . ($body['message'] ?? '') . ' [' . json_encode($body, JSON_UNESCAPED_UNICODE) . ']');
    }
    /**
     * 漫画签到
     *
     * @return mixed
     */
    public function manga_sign()
    {
        $body = $this->mangaApi('https://manga.bilibili.com/twirp/activity.v1.Activity/ClockIn');
        if (($body['code'] ?? -1) == 0) {
            return array('code' => 1, 'message' => '漫画签到成功');
        }
        return array('code' => 0, 'message' => '漫画签到失败：' . ($body['msg'] ?? $body['message'] ?? ''));
    }

    /**
     * 漫画分享
     *
     * @return mixed
     */
    public function manga_share()
    {
        $body = $this->mangaApi('https://manga.bilibili.com/twirp/activity.v1.Activity/ShareComic');
        if (($body['code'] ?? -1) == 0) {
            return array('code' => 1, 'message' => '漫画分享成功');
        }
        return array('code' => 0, 'message' => '漫画分享失败：' . ($body['msg'] ?? $body['message'] ?? ''));
    }


    /** 漫画 twirp JSON 请求 */
    private function mangaApi($url)
    {
        try {
            $client = new \GuzzleHttp\Client(array('verify' => true, 'http_errors' => false));
            $response = $client->post($url, array(
                'headers' => array(
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/95.0.4638.69 Safari/537.36',
                    'Content-Type' => 'application/json',
                    'Cookie' => $this->cookie,
                    'Referer' => 'https://manga.bilibili.com/',
                ),
                'json' => array('platform' => 'android'),
            ));
            return json_decode($response->getBody()->getContents(), true);
        } catch (\Throwable $e) {
            return array('code' => -1, 'msg' => $e->getMessage());
        }
    }

    /**
     * PC 端每日礼包
     *
     * @return mixed
     */
    public function dailyBagPC()
    {
        $url = 'https://api.live.bilibili.com/xlive/web-ucenter/v1/sign/DoSign';
        $ret = Curl::get('pc', $url, array(), $this->cookie, array());
        $body = json_decode($ret['body'], true);
        if (($body['code'] ?? -1) == 0) {
            return array('code' => 1, 'message' => '直播中心签到成功');
        }
        return array('code' => 0, 'message' => '直播中心签到失败：' . ($body['message'] ?? ''));
    }

    /**
     * APP 端每日礼包
     *
     * @return mixed
     */
    public function dailyBagAPP()
    {
        $url = 'https://api.live.bilibili.com/xlive/app-ucenter/v1/sign/DoSign';
        $ret = Curl::get('pc', $url, array(), $this->cookie, array());
        $body = json_decode($ret['body'], true);
        if (($body['code'] ?? -1) == 0) {
            return array('code' => 1, 'message' => 'APP端签到成功');
        }
        return array('code' => 0, 'message' => 'APP端签到失败：' . ($body['message'] ?? ''));
    }

    /**
     * PC 端心跳
     *
     * @return mixed
     */
    public function webHeart()
    {
        $url = 'https://api.live.bilibili.com/User/userOnlineHeart';
        $params = $this->wbiSign(array('csrf' => $this->csrf));
        $ret = Curl::post('pc', $url, $params, $this->cookie, array());
        $body = json_decode($ret['body'], true);
        if (($body['code'] ?? -1) == 0) {
            return array('code' => 1, 'message' => 'PC端心跳成功');
        }
        return array('code' => 0, 'message' => 'PC端心跳失败：' . ($body['message'] ?? ''));
    }

    /**
     * APP 端心跳
     *
     * @return mixed
     */
    public function appHeart()
    {
        $url = 'https://api.live.bilibili.com/mobile/userOnlineHeart';
        $ret = Curl::post('pc', $url, array('csrf' => $this->csrf), $this->cookie, array());
        $body = json_decode($ret['body'], true);
        if (($body['code'] ?? -1) == 0) {
            return array('code' => 1, 'message' => 'APP端心跳成功');
        }
        return array('code' => 0, 'message' => 'APP端心跳失败：' . ($body['message'] ?? ''));
    }
}
