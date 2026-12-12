<?php

namespace app\index\controller;

use app\index\model\Weblist;
use think\facade\Cache;
use think\facade\View;
use think\facade\Session;

/**
 * 前台控制器基类
 *
 * 构造时统一做三件事：
 *   1. QQ / 微信内置浏览器跳转拦截（引导用外部浏览器打开）
 *   2. 站点存在性校验（weblist 主站记录）
 *   3. 缓存当前访问域名
 */
class Common
{

    /**
     * 初始化
     */
    public function __construct()
    {
        // QQ / 微信内建浏览器拦截（功能开关：sys.is_qqjump）
        if (config('sys.is_qqjump') == 1) {
            $this->blockInAppBrowser();
        }

        if (!Session::has('csrf_token')) Session::set('csrf_token', bin2hex(random_bytes(32)));
        View::assign('csrf_token', Session::get('csrf_token'));
        // 站点校验：主站记录必须存在
        $this->checkWebSite();
    }


    /**
     * 拦截 QQ / 微信内置浏览器
     *
     * 命中时返回一个 Word 文档流（触发"用浏览器打开"提示页）。
     */
    protected function blockInAppBrowser()
    {
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $isInApp = strpos($ua, 'QQ/') !== false || strpos($ua, 'MicroMessenger') !== false;

        if (!$isInApp) {
            return;
        }

        // 带 open 参数时强制走 Word 下载提示
        if (input('get.open') && strpos($ua, 'MicroMessenger') !== false) {
            header('Content-Disposition: attachment; filename="load.doc"');
            header('Content-Type: application/vnd.ms-word;charset=utf-8');
        } else {
            header('Content-type:text/html;charset=utf-8');
        }

        exit(View::fetch('common/jump'));
    }


    /**
     * 站点存在性校验
     */
    protected function checkWebSite()
    {
        $site = Weblist::where('web_id', '=', 1)->find();
        if (!$site) {
            exit('<h3>网站不存在或未配置</h3>');
        }

        // 缓存当前访问域名（多站点场景使用）
        Cache::set('domain', $_SERVER['HTTP_HOST']);
    }
}
