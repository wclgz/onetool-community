<?php

namespace app\index\controller;

use app\index\model\Users;
use think\facade\Request;
use think\facade\Session;
use think\facade\View;

/**
 * QQ 授权登录回调
 *
 * 依赖自建的 QQ OAuth 云端服务（地址配置：sys.qq_oauth_api / sys.qq_oauth_info_api）。
 * 云端服务负责 QQ 扫码/账密登录，返回 code；本站用 code 换 QQ 信息完成绑定。
 *
 * 自建服务需实现两个接口：
 *   1. 授权入口  {qq_oauth_api}?state=xx&type=qqlogin&redirect_uri=回调地址
 *   2. 信息换取  {qq_oauth_info_api}?code=xx&type=qqlogin  → {nickname, uin, ...}
 */
class Oauth extends Common
{

    /**
     * 授权完成回调（QQ 云端 → 本站）
     *
     * @return \think\response\View
     */
    public function qq_callback()
    {
        $token = Request::get('code');
        $state = Request::get('state');

        // 参数校验
        if (empty($token) || empty($state)) {
            View::assign(array('msg' => '参数错误', 'url' => url('/index/console')));
            return View::fetch('common/alert');
        }

        // state 防 CSRF 校验
        if (cookie('oauth_state') != $state) {
            View::assign(array('msg' => 'QQ授权验证失败', 'url' => url('/index/console')));
            return View::fetch('common/alert');
        }

        // 用 code 换 QQ 信息
        $qqInfo = $this->getOauthInfo($token);
        if (!$qqInfo) {
            View::assign(array('msg' => '获取登录QQ信息失败', 'url' => url('/index/console')));
            return View::fetch('common/alert');
        }

        // 一次性授权码只用于换取 QQ 信息，用户必须已有本站账号
        $userInfo = Users::where('token', '=', $token)->where('web_id', '=', WEB_ID)->find();
        if (!$userInfo) {
            cookie('oauth_state', null);
            View::assign(array('msg' => 'QQ 未绑定本站用户，请先登录后绑定', 'url' => url('/index/index')));
            return View::fetch('common/alert');
        }

        Users::qqlogin($userInfo);
        cookie('oauth_state', null);
        return redirect(url('/index/console'));
    }


    /**
     * 用 code 换取 QQ 信息
     *
     * @param string $code 授权码
     * @return array|null QQ 信息（失败返回 null）
     */
    public function getOauthInfo($code)
    {
        // 云端信息接口（自建服务后在后台配置）
        $api = config('sys.qq_oauth_info_api') ?: '';
        if (!$api || !preg_match('#^https://#i', $api)) return null;
        // code 必须编码，防止注入额外查询参数
        $url = $api . '?code=' . urlencode($code) . '&type=qqlogin';
        $json = curl_get($url);
        $data = json_decode($json, true);
        return is_array($data) ? $data : null;
    }


    /**
     * 绑定 QQ 回调（登录状态下把 QQ 绑到当前账号）
     *
     * @return \think\response\View
     */
    public function qq_set_callback()
    {
        $token = Request::get('code');
        $state = Request::get('state');

        if (cookie('oauth_state') != $state) {
            View::assign(array('msg' => 'QQ授权验证失败', 'url' => url('/index/console')));
            return View::fetch('common/alert');
        }

        $qqInfo = $this->getOauthInfo($token);
        if (!$qqInfo) {
            View::assign(array('msg' => '获取登录QQ信息失败', 'url' => url('/index/console')));
            return View::fetch('common/alert');
        }

        // 检查 QQ 是否已被占用
        $userInfo = Users::where('token', '=', $token)->find();
        if ($userInfo) {
            cookie('oauth_state', null);
            View::assign(array('msg' => '该QQ账号已绑定过或绑定过其他用户', 'url' => url('/index/index')));
            return View::fetch('common/alert');
        }

        // 写入绑定信息（nickname 可能缺省；update 返回 0 行也属成功）
        $update = array(
            'token' => $token,
            'nickname' => $qqInfo['nickname'] ?? '',
        );
        if (Users::updateByUid(Session::get('user.uid'), $update) !== false) {
            $userInfo = Users::where('token', '=', $token)->find();
            Users::qqlogin($userInfo);
            cookie('oauth_state', null);
            return redirect(url('/index/console'));
        }

        cookie('oauth_state', null);
        View::assign(array('msg' => '更改失败，请重试', 'url' => url('/index/console')));
        return View::fetch('common/alert');
    }
}
