<?php
namespace app\index\controller;

use app\service\CredentialBox;
use app\index\model\Accounts;
use app\index\model\Info;
use app\index\model\Jobs;
use app\index\model\Kms;
use app\index\model\Notice;
use app\index\model\Tasks;
use app\index\model\Users;
use app\service\DgService;
use qq\Dg;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\facade\Cache;
use think\facade\Request;
use think\facade\Session;
use think\facade\View;

class Console extends Common
{
    protected $middleware = ['app\middleware\CheckLoginUser'];

    public function __construct()
    {
        parent::__construct();
    }

    /**
     * 入口：按 cronkey 校验后调度未执行任务
     *
     * @return mixed
     */
    public function index()
    {
        $data = array();
        $data['webTitle'] = '控制中心';
        $data['notice'] = Notice::getNoticeList();
        $data['user_count'] = Users::userCount();
        $data['account_count'] = Accounts::accountCount();
        $data['job_count'] = Jobs::jobCount();
        $data['execute_count'] = Info::executeCount();
        $data['quota_used'] = Accounts::getMyAccountNum();
        $data['agent'] = is_Agent_Name(session('user.agent'));
        View::assign($data);
        return View::fetch('console/index');
    }


    /** 平台通用：账号列表 / 添加 / 管理 */
    private function platformPage($type, $act, $webTitle = '账号列表')
    {
        if ($act == 'add') {
            return View::fetch('console/' . $type . '/add');
        }
        if ($act == 'info') {
            $paramName = array(
                'netease' => 'user_id', 'bilibili' => 'mid', 'qq' => 'uin',
                'sport' => 'uid', 'iqiyi' => 'uid', 'tieba' => 'uid',
                'mihoyo' => 'uid', 'heybox' => 'uid',
            );
            $user_id = Request::param(isset($paramName[$type]) ? $paramName[$type] : 'user_id');
            $user_data = Accounts::findByUserId($user_id);
            if (!$user_data || $user_data['uid'] != Session::get('user.uid')) {
                return resultView('非法请求', '/index/console');
            }
            $data = array();
            $data['webTitle'] = '管理账号';
            $user_data['data'] = CredentialBox::unserializeAccount($user_data['data']);
            $data['data'] = $user_data;
            $data['job'] = Jobs::findByUserId($type, $user_id);
            if ($type == 'qq') {
                try {
                    $dg_uin = app(\app\service\DgService::class)->getUinInfo((string)($user_data['data']['uin'] ?? ''));
                } catch (\Throwable $e) {
                    $dg_uin = [];
                }
                View::assign('dg_uin', is_array($dg_uin) ? $dg_uin : []);
            }
            View::assign($data);
            return View::fetch('console/' . $type . '/info');
        }
        $data = array();
        $data['webTitle'] = $webTitle;
        $data['search'] = Request::get('uin', Request::get('search', ''));
        $data['list'] = Accounts::getMyList($type);
        View::assign($data);
        return View::fetch('console/' . $type . '/list');
    }

    /**
     * netease 操作
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
    public function netease($act = null)
    {
        return $this->platformPage('netease', $act);
    }

    /**
     * bilibili 操作
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
    public function bilibili($act = null)
    {
        return $this->platformPage('bilibili', $act);
    }

    /**
     * sport 操作
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
    public function sport($act = null)
    {
        return $this->platformPage('sport', $act);
    }

    /**
     * iqiyi 操作
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
    public function iqiyi($act = null)
    {
        return $this->platformPage('iqiyi', $act);
    }

    /**
     * qq 操作
     *
     * @param mixed $act           动作
     * @param mixed $dgService     代购服务（自动注入）
     *
     * @return mixed
     */
    public function qq($act = null, DgService $dgService = null)
    {
        return $this->platformPage('qq', $act);
    }

    /**
     * tieba 操作
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
    public function tieba($act = null)
    {
        return $this->platformPage('tieba', $act);
    }

    /**
     * heybox 操作
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
    public function heybox($act = null)
    {
        return $this->platformPage('heybox', $act);
    }

    /**
     * mihoyo 操作
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
    public function mihoyo($act = null)
    {
        if ($act == 'add') {
            return View::fetch('console/mihoyo/add');
        }
        if ($act == 'add2') {
            return View::fetch('console/mihoyo/add2');
        }
        if ($act == 'info') {
            $user_id = Request::param('uid');
            $user_data = Accounts::findByUserId($user_id);
            if (!$user_data || $user_data['uid'] != Session::get('user.uid')) {
                return resultView('非法请求', '/index/console');
            }
            $data = array();
            $data['webTitle'] = '管理账号';
            $user_data['data'] = CredentialBox::unserializeAccount($user_data['data']);
            $data['data'] = $user_data;
            $data['job'] = Jobs::findByUserId('mihoyo', $user_id);
            View::assign($data);
            return View::fetch('console/mihoyo/info');
        }
        $data = array();
        $data['webTitle'] = '账号列表';
        $data['list'] = Accounts::getMyList('mihoyo');
        View::assign($data);
        return View::fetch('console/mihoyo/list');
    }

    /**
     * epic 操作
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
    public function epic($act = null)
    {
        $epic = new \epic\Epic();
        $d = Cache::remember('epic_weekly_game_' . WEB_ID, function () use ($epic) {
            return $epic->getWeeklyFreeGames();
        }, 600);
        if (!$d) {
            Cache::delete('epic_weekly_game');
        }
        $job = Jobs::where('uid', '=', Session::get('user.uid'))
            ->where('type', '=', 'epic')
            ->where('do', '=', 'weeklyGameNotify')
            ->find();
        $data = array();
        $data['webTitle'] = '每周免费游戏';
        $data['list'] = $d;
        $data['job'] = $job ?? array('user_id' => '', 'state' => 0, 'data' => serialize(array('timing' => '')));
        View::assign($data);
        return View::fetch('console/epic/weeklyGame');
    }

    /**
     * shop 操作
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
    public function shop($act = null)
    {
        $method = config('sys.OrderPlacementMethod');
        $site = config('sys.is_site');
        $agent = Session::get('user.agent');
        if ($act == 'site') {
            $site_url = explode(',', config('sys.site_url') ?? '');
            $data = array();
            $data['webTitle'] = '开通分站';
            $data['site_url'] = $site_url;
            View::assign($data);
            return View::fetch('console/shop/site');
        }
        $buy_types = array('vip', 'quota', 'site', 'agent', 'card', 'money');
        if (in_array($act, $buy_types)) {
            $title = $act == 'money' ? '余额' : $act;
            View::assign('webTitle', '购买' . $title);
            return View::fetch('console/shop/' . $act);
        }
        return resultView('非法请求', '/index/console');
    }

    /**
     * tool 操作
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
    public function tool($act = null)
    {
        if ($act == 'analyse') {
            View::assign('webTitle', '视频解析');
            return View::fetch('console/tool/video_analyse');
        }
        View::assign('webTitle', '视频解析');
        return View::fetch('console/tool/video_analyse');
    }

    /**
     * 收款码页面
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
    public function qrcode($act = null)
    {
        if ($act == 'create') {
            View::assign('webTitle', '收款码合一');
            return View::fetch('console/qrcode/create');
        }
        $data = array();
        $data['webTitle'] = '账号列表';
        $data['list'] = Accounts::getMyList('qrcode');
        View::assign($data);
        return View::fetch('console/qrcode/list');
    }

    /**
     * user 操作
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
    public function user($act = null)
    {
        if ($act == 'faq') {
            View::assign('webTitle', '帮助中心');
            return View::fetch('console/user/faq');
        }
        View::assign('webTitle', '个人资料');
        return View::fetch('console/user/profile');
    }

    /**
     * agent 操作
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
    public function agent($act = null)
    {
        $data = array();
        $data['all'] = Kms::getMyList();
        $data['used'] = Kms::getMyList(null, 'used');
        View::assign($data);
        return View::fetch('console/agent/index');
    }
}
