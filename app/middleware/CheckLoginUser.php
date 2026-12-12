<?php

namespace app\middleware;

use app\index\model\Users;
use think\facade\Session;
use think\facade\View;

class CheckLoginUser
{

    /**
     * @var string[]
     */
    private $authController = [
        'Oauth/qq_callback',
    ];


    /**
     * 处理请求
     * @param \think\Request $request
     * @param \Closure       $next
     */
    public function handle($request, \Closure $next)
    {
        // 判断是否登录
        if (empty(Session::get('user'))) {
            if (in_array($request->controller() . '/' . $request->action(), $this->authController)) {
                // 继续执行进入到控制器
                return $next($request);
            }
            // 未登录 跳转到登录页面
            return redirect('/index/login/login');
        } else {
            // 已登录 读取用户信息并存入Session
            // 校验 uid + sid + 归属站点（防止跨站复用会话）
            $ret = Users::where('uid', '=', Session::get('user.uid'))->where('web_id', '=', WEB_ID)->find();
            if (!$ret || (int)$ret['state'] !== 1 || Session::get('user.sid') !== $ret['sid']) {
                Session::delete('user');
                return redirect('/index/login/login');
            } else {
                $session_data = Users::where('uid', '=', $ret['uid'])->where('web_id', '=', WEB_ID)->withoutField('password')->find();
                Session::set('user', $session_data->toArray());
            }
            //检测用户VIP是否过期（仅在有到期时间且确实过期时写库，避免每请求无谓 UPDATE）
            $vipEnd = Session::get('user.vip_end');
            if (!empty($vipEnd)) {
                $vipEndTs = strtotime($vipEnd);
                if ($vipEndTs !== false && $vipEndTs < time()) {
                    Users::where('uid', '=', Session::get('user.uid'))->where('web_id', '=', WEB_ID)->update(['vip_start' => NULL, 'vip_end' => NULL]);
                }
            }
        }
        if ($request->action() == 'agent' && empty(Session::get('user.agent'))) {
            // 无代理权限
            View::assign(['msg' => '权限不足', 'url' => '/index/console']);
            exit(View::fetch('common/alert'));
        }
        // 继续执行进入到控制器
        return $next($request);
    }
}
