<?php
namespace app\index\controller;
use Analyse\Video;
use think\facade\Request;

class Tool extends Common {
    /** 视频解析需登录，防止匿名滥用服务端出站请求 */
    protected $middleware = ["app\middleware\CheckLoginUser"];

    /**
     * 视频解析入口
     */
    public function analyse() {
        $url = Request::post('url');
        if (!$url) {
            return resultJson(-1, '请输入视频链接');
        }
        // 只允许抖音分享域名，拒绝任意 URL/重定向/内网请求
        $parsed = parse_url((string)$url);
        $host = strtolower($parsed['host'] ?? '');
        if (($parsed['scheme'] ?? '') !== 'https' || !in_array($host, array('v.douyin.com', 'www.douyin.com'), true)) {
            return resultJson(0, '仅支持 https://v.douyin.com/ 或 https://www.douyin.com/ 链接');
        }
        $video = new Video();
        $result = $video->douyin($url);
        if ($result) {
            return $result;
        }
        return resultJson(100, '解析失败');
    }


    /**
     * URL 平台识别
     */
    public function parses_url($url) {
        $platforms = array(
            'douyin' => '/douyin\.com|v\.douyin\.com|iesdouyin\.com/i',
            'kuaishou' => '/kuaishou\.com|gifshow\.com|chenzhongtech\.com/i',
            'xigua' => '/ixigua\.com/i',
            'weishi' => '/weishi\.qq\.com/i',
            'pipigaoxiao' => '/pipigaoxiao\.com/i',
        );
        foreach ($platforms as $name => $pattern) {
            if (preg_match($pattern, $url, $matches)) {
                return $name;
            }
        }
        return null;
    }
}
