<?php

namespace app\middleware;

use think\facade\Db;
use think\facade\Config;
use think\facade\Session;

class LoadConfigs
{


    /**
     * 处理请求
     * @param \think\Request $request
     * @param \Closure $next
     */
    public function handle($request, \Closure $next)
    {
        //判断是否安装
        if (!file_exists(root_path() . 'config/Db.php')){
            header("Location:/install");
            exit;
        }
        // Host 头为空时直接拒绝，避免异常匹配
        $acc_domain = $_SERVER['HTTP_HOST'] ?? '';
        if ($acc_domain === '') {
            exit('访问域名不能为空');
        }
        $web_domain_list = Db::name('weblist')
            ->where('domain', '=', $acc_domain)
            ->whereOr('domain2', '=', $acc_domain)
            ->find();
        if ($web_domain_list) {
            define('WEB_ID', $web_domain_list['web_id']);
            define('PREFIX', $web_domain_list['prefix']);
            define('WEB_KEY', md5($web_domain_list['web_key']));
            $res = Db::table($web_domain_list['prefix'] . 'configs')->select();
            $config = array();
            $config2 = array();
            foreach ($res as $k => $v) {
                $config = array_merge($config, array($res[$k]['k'] => $res[$k]['v']));
            }
            foreach ($web_domain_list as $key => $val) {
                $config2 = array_merge($config2, array($key => $val));
            }
            config::set($config, 'sys');
            config::set($config2, 'web');
            // 任务回调密钥：必须在 sys 配置加载后计算，否则 cronkey 为 null 会退化为固定常量
            define('RUN_KEY', md5(config('sys.cronkey') . '|run'));
        } else {
            exit('此站点未开通');
        }
        //判断站点是否过期（end_time 为空视为未设置到期时间，不拦截）
        if (WEB_ID != 1 && !empty($web_domain_list['end_time'])) {
            $endTs = strtotime($web_domain_list['end_time']);
            if ($endTs !== false && $endTs < time()) {
                exit('该站点已过期');
            }
        }
        if (WEB_ID != 1 && $web_domain_list['status'] != 1) {
            exit('该站点已被封禁');
        }
        // 继续执行进入到控制器
        return $next($request);
    }
}