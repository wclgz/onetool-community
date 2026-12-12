<?php

namespace bilibili;

use Exception;
use GuzzleHttp\Pool;
use GuzzleHttp\Client;
//use BiliHelper\Tool\Generator;
use GuzzleHttp\Exception\RequestException;

class Curl
{
    private static Client $client;

    private static string $buvid = '';


    /**
     * @use POST请求
     * @param $os
     * @param $url
     * @param array $params
     * @param array $headers
     * @param float $timeout
     * @return mixed
     */
    public static function post($os, $url, array $params = [], string $cookie = '', array $headers = [], float $timeout = 30.0)
    {
        //Log::debug("POST: $url");
        $headers = self::getHeaders($os, $headers, $cookie);
        $payload['form_params'] = count($params) ? $params : [];
        $options = self::getClientOpt($payload, $headers, $timeout);
        $request = self::clientHandle($url, 'post', $options);
        //Log::debug($body);
        $header = '';
        foreach ($request->getHeaders() as $name => $values) {
            $header .= $name . ': ' . implode(', ', $values) . "\r\n";
        }
        return [
            'header' => $header,
            'body' => $request->getBody()->getContents(),
        ];
    }


    /**
     * @use GET请求
     * @param $os
     * @param $url
     * @param array $params
     * @param array $headers
     * @param float $timeout
     * @return mixed
     */
    public static function get($os, $url, array $params = [], string $cookie = '', array $headers = [], float $timeout = 30.0)
    {
        //Log::debug("GET: $url");
        $headers = self::getHeaders($os, $headers, $cookie);
        $payload = array();
        if (count($params)) {
            $payload['query'] = $params;
        }
        $options = self::getClientOpt($payload, $headers, $timeout);
        $request = self::clientHandle($url, 'get', $options);
        //Log::debug($body);
        $header = '';
        foreach ($request->getHeaders() as $name => $values) {
            $header .= $name . ': ' . implode(', ', $values) . "\r\n";
        }
        return [
            'header' => $header,
            'body' => $request->getBody()->getContents(),
        ];
    }


    /**
     * @use 请求中心异常处理
     * @param string $url
     * @param string $method
     * @param array $options
     * @return mixed
     */
    private static function clientHandle(string $url, string $method, array $options)
    {
        // 最多重试 3 次、每次间隔 1 秒（原 40×15s 会在风控时阻塞计划任务 10 分钟）
        $max_retry = range(1, 3);
        foreach ($max_retry as $retry) {
            try {
                $response = call_user_func_array([self::$client, $method], [$url, $options]);
                if (is_null($response) or empty($response)) throw new Exception("Value IsEmpty");
                return $response;
            } catch (RequestException $e) {
                // 调试信息不再输出到响应（避免泄露）
            } catch (Exception $e) {
                // $e->getHandlerContext()
            }
            //Log::warning("Target -> URL: $url METHOD: $method");
            //Log::warning("CURl -> RETRY: $retry ERROR: {$e->getMessage()} ERRNO: {$e->getCode()} STATUS:  Waiting for recovery!");
            sleep(1);
        }
        // 不直接 exit（会终止整个进程），抛异常由调用方处理
        throw new \Exception('网络异常，超出最大尝试次数');
    }


    /**
     * @use 获取请求配置
     * @param array $add_options
     * @param array $headers
     * @param float $timeout
     * @return array
     */
    private static function getClientOpt(array $add_options, array $headers = [], float $timeout = 30.0): array
    {
        self::$client = new Client();
        $default_options = [
            'headers' => $headers,
            'timeout' => $timeout,
            'http_errors' => false,
            // 登录态 Cookie 随请求传输，必须校验证书
            'verify' => true,
        ];
        return array_merge($default_options, $add_options);
    }


    /**
     * @use 获取Headers
     * @param string $os
     * @param array $headers
     * @return array
     */
    private static function getHeaders(string $os = 'app', array $headers = [], string $cookie = ''): array
    {
        // 首次使用时生成随机 buvid（UUID 形式，进程内复用）
        if (self::$buvid === '') {
            self::$buvid = sprintf('%08x-%04x-%04x-%04x-%012x', mt_rand(0, 0xffffffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffffffffffff));
        }
        $app_headers = [
            'env' => 'prod',
            'APP-KEY' => 'android',
            'Buvid' => self::$buvid,
            'Accept' => '*/*',
            'Accept-Encoding' => 'gzip',
            'Accept-Language' => 'zh-cn',
            'Connection' => 'keep-alive',
            'User-Agent' => 'Mozilla/5.0 BiliDroid/6.51.0 (bbcallen@gmail.com) os/android model/MuMu mobi_app/android build/6510400 channel/bili innerVer/6510400 osVer/7.1.2 network/2',
            // 'Content-Type' => 'application/x-www-form-urlencoded',
            // 'User-Agent' => 'Mozilla/5.0 BiliDroid/5.51.1 (bbcallen@gmail.com)',
            // 'Referer' => 'https://live.bilibili.com/',
        ];
        $pc_headers = [
            'Accept' => "application/json, text/plain, */*",
            'Accept-Encoding' => 'gzip, deflate',
            'Accept-Language' => "zh-CN,zh;q=0.9",
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/95.0.4638.69 Safari/537.36 Edg/95.0.1020.53',
            // 'Content-Type' => 'application/x-www-form-urlencoded',
            // 'Referer' => 'https://live.bilibili.com/',
            // Referer/Origin 必须带：B 站对缺失来源的 POST 会返回风控验证页（HTML），导致 JSON 解析失败
            'Referer' => 'https://www.bilibili.com/',
            'Origin' => 'https://www.bilibili.com',
        ];
        $other_headers = [
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/98.0.4758.102 Safari/537.36 Edg/98.0.1108.56',
        ];
        // $os 白名单，防止动态变量名注入
        $os = in_array($os, array('app', 'pc', 'other'), true) ? $os : 'other';
        $default_headers = ${$os . "_headers"} ?? $other_headers;
        if (in_array($os, ['app', 'pc', 'other']) && $cookie != "") {
            $default_headers['Cookie'] = $cookie;
        }
        return array_merge($default_headers, $headers);
    }


    /**
     * @use 关联数组转字符串
     * @param array $array
     * @return string
     */
    private static function arr2str(array $array): string
    {
        $tmp = '';
        foreach ($array as $key => $value) {
            $tmp .= "$key:$value\r\n";
        }
        return $tmp;
    }


}
