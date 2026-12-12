<?php
namespace app\admin\controller;
use app\admin\model\Notice;
use app\admin\model\Tasks;
use app\admin\model\Weblist;
use app\index\controller\Common;
use app\index\model\Info;
use app\index\model\Jobs;
use app\index\model\Users;
use app\service\DgService;
use think\facade\View;
class System extends Common {
    /** 后台页面必须登录且为本站管理员 */
    protected $middleware = [
        "app\middleware\CheckLoginUser",
        "app\middleware\CheckUserPower",
    ];
    /**
     * 入口：按 cronkey 校验后调度未执行任务
     *
     * @return mixed
     */
public function index() {
$data = array();
$data['webTitle'] = '后台管理';
$data['job_count'] = Jobs::jobCount();
$data['execute_count'] = Info::executeCount();
$data['user_count'] = Users::userCount();
$data['agent_count'] = Users::agentCount();
$data['notices'] = Notice::getAdminNoticeList();
$data['user_qq'] = config('sys.user_qq');
$data['web_id'] = WEB_ID;
View::assign($data);
return View::fetch('system/index');
}
    /**
     * set 操作
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
public function set($act=null) {
$titles = array(
'info' => array('webTitle' => '网站信息设置', 'view' => 'system/set/info'),
'plugin' => array('webTitle' => '功能插件设置', 'view' => 'system/set/plugin'),
'cron' => array('webTitle' => '任务监控列表', 'view' => 'system/set/cron'),
'reg' => array('webTitle' => '注册账号配置', 'view' => 'system/set/reg'),
'mail' => array('webTitle' => '邮箱信息设置', 'view' => 'system/set/mail'),
'template' => array('webTitle' => '前台模板设置', 'view' => 'system/set/template'),
);
if ($act == 'template') {
$index_data = array();
foreach (glob(app_path() . 'index/view/index/*/readme.json') as $f) {
$t = json_decode(file_get_contents($f), true);
if ($t) $index_data[] = $t;
}
$login_data = array();
foreach (glob(app_path() . 'index/view/login/*/readme.json') as $f) {
$t = json_decode(file_get_contents($f), true);
if ($t) $login_data[] = $t;
}
View::assign('index_data', $index_data);
View::assign('login_data', $login_data);
View::assign('num', count($index_data) + count($login_data));
View::assign('start', 1);
}
if (!isset($titles[$act])) {
return resultView('非法请求', '/index/console');
}
View::assign($titles[$act]);
return View::fetch($titles[$act]['view']);
}
    /**
     * pay 操作
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
public function pay($act=null) {
$titles = array(
'set' => array('webTitle' => '网站支付配置', 'view' => 'system/pay/set'),
'order' => array('webTitle' => '网站订单列表', 'view' => 'system/pay/order'),
'vip' => array('webTitle' => 'VIP价格设置', 'view' => 'system/pay/vip'),
'quota' => array('webTitle' => '配额价格设置', 'view' => 'system/pay/quota'),
'agent' => array('webTitle' => '代理价格设置', 'view' => 'system/pay/agent'),
'dg' => array('webTitle' => '等级代练价格设置', 'view' => 'system/pay/dg'),
'site' => array('webTitle' => '分站价格设置', 'view' => 'system/pay/site'),
);
if (!isset($titles[$act])) {
return resultView('非法请求', '/index/console');
}
if ($act == 'dg') {
$price = array(
'all' => array('month' => config('sys.dg_all_price_1', 0), 'quarter' => config('sys.dg_all_price_3', 0), 'half' => config('sys.dg_all_price_6', 0), 'year' => config('sys.dg_all_price_12', 0), 'forever' => config('sys.dg_all_price_999', 0)),
'player' => array('month' => config('sys.dg_player_price_1', 0), 'quarter' => config('sys.dg_player_price_3', 0), 'half' => config('sys.dg_player_price_6', 0), 'year' => config('sys.dg_player_price_12', 0), 'forever' => config('sys.dg_player_price_999', 0)),
'sign' => array('month' => config('sys.dg_sign_price_1', 0), 'quarter' => config('sys.dg_sign_price_3', 0), 'half' => config('sys.dg_sign_price_6', 0), 'year' => config('sys.dg_sign_price_12', 0), 'forever' => config('sys.dg_sign_price_999', 0)),
);
View::assign('price', $price);
}
View::assign($titles[$act]);
return View::fetch($titles[$act]['view']);
}
    /**
     * task 操作
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
public function task($act=null) {
$titles = array(
'set' => array('webTitle' => '系统任务设置', 'view' => 'system/task/set'),
'list' => array('webTitle' => '系统任务列表', 'view' => 'system/task/list'),
);
if (!isset($titles[$act])) {
return resultView('非法请求', '/index/console');
}
View::assign($titles[$act]);
return View::fetch($titles[$act]['view']);
}
    /**
     * data 操作
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
public function data($act=null) {
$views = array('notices' => '公告列表', 'tasks' => '任务列表', 'users' => '用户列表', 'accounts' => '账号列表', 'kms' => '卡密列表', 'sites' => '分站列表', 'orders' => '订单列表');
if (!isset($views[$act])) {
return resultView('非法请求', '/index/console');
}
View::assign('webTitle', $views[$act]);
return View::fetch('system/data/' . $act);
}
    /**
     * update 操作
     *
     * @return mixed
     */
public function update() {
return View::fetch('system/update');
}
}