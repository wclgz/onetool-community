<?php

namespace app\middleware;

use think\facade\Session;

/** 对业务写操作执行同源 + CSRF token 校验；支付/任务通知由各自签名认证。 */
class CsrfGuard
{
    public function handle($request, \Closure $next)
    {
        if (!$request->isPost() || app()->http->getName() === 'install') return $next($request);
        $controller = strtolower($request->controller());
        if (in_array($controller, ['epay', 'alipay', 'oauth']) || app()->http->getName() === 'cron') return $next($request);
        $expected = (string)Session::get('csrf_token');
        $provided = (string)$request->header('X-CSRF-Token', $request->post('csrf_token', ''));
        if ($expected === '' || !hash_equals($expected, $provided)) {
            return json(['code' => 0, 'message' => 'CSRF 校验失败，请刷新页面后重试'], 403);
        }
        return $next($request);
    }
}
