<?php

namespace app\index\controller;

use app\index\model\Users;
use think\facade\Session;
use think\facade\View;
use think\response\Redirect;

/**
 * 登录/注册/找回密码控制器
 *
 * 登录模板由 web.login_template 配置决定（多套模板目录）。
 * QQ 授权登录走 Oauth 控制器，云端 API 地址在 sys.qq_oauth_api 配置，
 * 默认为占位地址，自建服务后在后台修改即可。
 */
class Login extends Common
{

    /**
     * 登录页
     *
     * @return \think\response\View|Redirect
     */
    public function login()
    {
        // 已登录直接进控制台
        if (Session::has('user')) {
            return redirect(url('/index/console/index'));
        }

        $template = config('web.login_template');
        return View::fetch('/login/' . $template . '/login');
    }


    /**
     * 注册页
     *
     * @return \think\response\View|Redirect
     */
    public function reg()
    {
        // 注册开关（resultView 返回 View 对象，必须 return 交给框架输出，exit 转字符串会 500）
        if (config('sys.reg_close') == 1) {
            return resultView('已关闭注册', '/');
        }
        if (Session::has('user')) {
            return redirect(url('/index/console/index'));
        }

        $template = config('web.login_template');
        return View::fetch('/login/' . $template . '/reg');
    }


    /**
     * 找回密码页
     *
     * @return \think\response\View
     */
    public function find()
    {
        $template = config('web.login_template');
        return View::fetch('/login/' . $template . '/find');
    }


    /**
     * 重置密码页（邮件链接入口，校验 token 与邮箱）
     *
     * @return \think\response\View
     */
    public function reset()
    {
        $template = config('web.login_template');
        $token = input('get.token');
        $mail = input('get.mail');

        // 参数完整性校验
        if (empty($token) || strlen($token) !== 32 || empty($mail)) {
            View::assign(array('msg' => '参数错误', 'url' => url('index')));
            return View::fetch('/common/alert');
        }

        // 令牌与邮箱匹配校验
        $user = Users::where('mail', '=', $mail)->find();
        if (!$user || $user['sid'] != $token) {
            View::assign(array('msg' => '令牌效验失败，请返回重试！', 'url' => url('login/find')));
            return View::fetch('/common/alert');
        }

        View::assign(array(
            'webTitle' => '设置新密码',
            'mail' => $mail,
        ));
        return View::fetch('login/' . $template . '/reset');
    }


    /**
     * QQ 授权登录入口
     *
     * 跳转到自建的 QQ OAuth 服务（地址见配置 sys.qq_oauth_api）。
     *
     * @return Redirect
     */
    public function qqLogin()
    {
        // 授权完成后跳回本站的回调地址
        $callBack = get_Domain() . 'index/oauth/qq_callback';

        // 防 CSRF 的 state
        $state = md5(uniqid((string)rand(), true));
        cookie('oauth_state', $state);

        // 云端 OAuth 地址（自建服务后在后台配置）
        $cloudApi = config('sys.qq_oauth_api') ?: '';

        if (!$cloudApi) {
            return $this->alert('QQ 授权服务未配置');
        }
        $loginUrl = $cloudApi . '?state=' . $state . '&type=qqlogin&redirect_uri=' . $callBack;
        return redirect($loginUrl);
    }
}
