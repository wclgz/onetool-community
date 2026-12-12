<?php

namespace xiaoheihe;

/**
 * 小黑盒网页版扫码登录
 * 接口来源：公开网页客户端协议（api.xiaoheihe.cn）
 */
class XhhQr
{
    const ALPHABET = 'AB45STUVWZEFGJ6CH01D237IXYPQRKLMN89';
    const API_BASE = 'https://api.xiaoheihe.cn';

    /**
     * 签名辅助
     *
     * @param mixed $v
     * @param mixed $v
     * @param mixed $v
     *
     * @return mixed
     */
    private static function dbl($v) { return (($v << 1) ^ ($v & 128 ? 27 : 0)) & 255; }
    /**
     * 签名辅助
     *
     * @param mixed $v
     * @param mixed $v
     * @param mixed $v
     *
     * @return mixed
     */
    private static function three($v) { return self::dbl($v) ^ $v; }
    /**
     * 签名辅助
     *
     * @param mixed $v
     * @param mixed $v
     *
     * @return mixed
     */
    private static function nine($v) { return self::three(self::dbl($v)); }
    /**
     * 签名辅助
     *
     * @param mixed $v
     * @param mixed $v
     *
     * @return mixed
     */
    private static function eleven($v) { return self::nine(self::three(self::dbl($v))); }
    /**
     * 签名辅助
     *
     * @param mixed $v
     * @param mixed $v
     * @param mixed $v
     * @param mixed $v
     *
     * @return mixed
     */
    private static function thirteen($v) { return self::eleven($v) ^ self::nine($v) ^ self::three($v); }

    /**
     * 字符映射
     *
     * @param mixed $s       
     * @param mixed $alphabet
     *
     * @return mixed
     */
    private static function mapChars($s, $alphabet)
    {
        $out = '';
        $len = strlen($alphabet);
        for ($i = 0; $i < strlen($s); $i++) {
            $out .= $alphabet[ord($s[$i]) % $len];
        }
        return $out;
    }

    /**
     * 每日签到
     *
     * @param mixed $path          路径
     * @param mixed $timestamp
     * @param mixed $nonce    
     *
     * @return mixed
     */
    private static function sign($path, $timestamp, $nonce)
    {
        $path = '/' . join('/', array_filter(explode('/', $path))) . '/';
        $alpha34 = substr(self::ALPHABET, 0, 33);
        $alpha32 = substr(self::ALPHABET, 0, 31);
        $parts = array(
            self::mapChars((string)($timestamp + 1), $alpha34),
            self::mapChars($path, self::ALPHABET),
            self::mapChars($nonce, self::ALPHABET),
        );
        $seed = '';
        $maxLen = max(strlen($parts[0]), strlen($parts[1]), strlen($parts[2]));
        for ($i = 0; $i < $maxLen; $i++) {
            foreach ($parts as $p) {
                $seed .= isset($p[$i]) ? $p[$i] : '';
            }
        }
        $seed = substr($seed, 0, 20);
        $digest = md5($seed);
        $a = ord($digest[26]); $b = ord($digest[27]); $c = ord($digest[28]); $d = ord($digest[29]);
        $mixed = array(
            self::thirteen($a) ^ self::eleven($b) ^ self::nine($c) ^ self::three($d),
            self::three($a) ^ self::thirteen($b) ^ self::eleven($c) ^ self::nine($d),
            self::nine($a) ^ self::three($b) ^ self::thirteen($c) ^ self::eleven($d),
            self::eleven($a) ^ self::nine($b) ^ self::three($c) ^ self::thirteen($d),
        );
        $checksum = (array_sum($mixed) + ord($digest[30]) + ord($digest[31])) % 100;
        return self::mapChars(substr($digest, 0, 5), $alpha32) . sprintf('%02d', $checksum);
    }

    /**
     * 参数签名
     *
     * @param mixed $path          路径
     *
     * @return mixed
     */
    private static function signedParams($path)
    {
        $timestamp = time();
        $nonce = strtoupper(md5($timestamp . bin2hex(random_bytes(16))));
        return array(
            'hkey' => self::sign($path, $timestamp, $nonce),
            '_time' => $timestamp,
            'nonce' => $nonce,
        );
    }

    /**
     * 发送请求
     *
     * @param mixed $path          路径
     * @param mixed $params        参数
     * @param mixed $cookies       登录态数组
     *
     * @return mixed
     */
    private static function request($path, $params = array(), $cookies = '')
    {
        $query = array(
            'os_type' => 'web',
            'app' => 'heybox',
            'client_type' => 'web',
            'version' => '999.0.4',
            'web_version' => '3.0',
            'x_app' => 'heybox_website',
            'x_client_type' => 'web',
            'x_os_type' => 'Mac',
        );
        $query = array_merge($query, $params, self::signedParams($path));
        $url = self::API_BASE . $path . '?' . http_build_query($query);
        $headers = array(
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
            'Origin: https://www.xiaoheihe.cn',
            'Referer: https://www.xiaoheihe.cn/',
            'Accept: application/json',
        );
        if ($cookies !== '') {
            $headers[] = 'Cookie: ' . $cookies;
        }
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_HEADER, 1);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        $raw = curl_exec($ch);
        curl_close($ch);
        $headerSize = substr($raw, 0, strpos($raw, "\r\n\r\n"));
        $body = substr($raw, strpos($raw, "\r\n\r\n") + 4);
        $cookiesOut = array();
        preg_match_all('/^Set-Cookie:\s*([^=]+)=([^;]*)/mi', $headerSize, $m, PREG_SET_ORDER);
        foreach ($m as $ck) {
            $cookiesOut[trim($ck[1])] = trim($ck[2]);
        }
        return array('body' => json_decode($body, true), 'cookies' => $cookiesOut);
    }


    /** 获取扫码登录二维码 */
    public function getQrimg()
    {
        $ret = self::request('/account/get_qrcode_url/', array('app' => 'web'));
        $result = $ret['body']['result'] ?? null;
        if (!$result || empty($result['qr_url'])) {
            return array('code' => 0, 'message' => '获取二维码失败');
        }
        $url = $result['qr_url'];
        parse_str((string)parse_url($url, PHP_URL_QUERY), $q);
        $token = $q['qr'] ?? '';
        if ($token === '') {
            return array('code' => 0, 'message' => '二维码解析失败');
        }
        return array('code' => 1, 'url' => $url, 'token' => $token);
    }


    /** 轮询扫码状态 */
    public function qrLogin($token)
    {
        $ret = self::request('/account/qr_state/', array('app' => 'web', 'qr' => $token));
        $result = $ret['body']['result'] ?? null;
        $state = $result['error'] ?? 'wait';
        if ($state === 'wait' || $state === 'ready') {
            return array('code' => 800, 'message' => $state === 'wait' ? '等待扫码中' : '已扫码，请在手机上确认');
        }
        if ($state === 'ok') {
            $heyboxId = $result['heybox_id'] ?? $result['profile']['heybox_id'] ?? $result['account_detail']['userid'] ?? '';
            $cookies = $ret['cookies'];
            $pkey = $cookies['user_pkey'] ?? $cookies['pkey'] ?? ($result['pkey'] ?? '');
            if (!$heyboxId || !$pkey) {
                return array('code' => 0, 'message' => '登录凭证不完整，请重试');
            }
            return array('code' => 1, 'message' => '登录成功', 'data' => array(
                'user_id' => (string)$heyboxId,
                'pkey' => $pkey,
                'nickname' => $result['profile']['nickname'] ?? '',
                'avatar' => $result['profile']['avatar'] ?? '',
            ));
        }
        return array('code' => 0, 'message' => '二维码已失效，请重新获取');
    }
}
