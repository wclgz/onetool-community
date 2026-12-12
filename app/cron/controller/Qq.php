<?php

namespace app\cron\controller;

use app\service\CronDispatch;
use app\service\CredentialBox;
use app\index\model\TaskLogs;
use app\index\model\Info;
use app\index\model\Accounts;
use app\index\model\Jobs;
use app\index\model\Tasks;
use app\index\model\Users;
use qq\QHelper as qqAPI;
use Exception;
use think\facade\Request;

class Qq extends Common
{

    /**
     * 入口：按 cronkey 校验后调度未执行任务
     *
     * @return mixed
     */
    public function index()
    {
        $cronkey = Request::get('cronkey');
        if (empty($cronkey) || $cronkey != config('sys.cronkey')) {
            $res = ['code' => -1000, 'message' => 'CronKey Access Denied!'];
            exit(json_encode($res, JSON_UNESCAPED_UNICODE));
        }
        $urls = [];
        $vip_expired_userIds = [];
        $jobs = Jobs::getUnexecutedList('qq'); // 获取未执行任务列表
        if (count($jobs) == 0) {
            return resultJson(-1002, '没有要执行的任务');
        }
        foreach ($jobs as $job) {
            if (in_array($job['user_id'], $vip_expired_userIds)) continue;
            $user = Users::where('uid' , '=' , $job['uid'])->find();
            if($user == null){
                Jobs::delJob('qq',$job['user_id']);
                continue;
            }
            $task = Tasks::where('type', '=', 'qq')->where('execute_name', '=', $job['do'])->find();
            $account = Accounts::where('type', '=', 'qq')->where('user_id', '=', $job['user_id'])->find();
            if ($account == null) {
                Accounts::delById($job['user_id']);
                Jobs::delJob('qq',$job['user_id']);
                continue;
            }
            if ($task['vip'] == 1 && strtotime($user['vip_end'] ?? '') < time()) {  // 判断会员功能、用户会员是否过期
                $this->vipExpired('qq', $user['uid'], $job['user_id']); // 会员过期处理
                // 将VIP过期的任务用户id放入一个数组，用于后续判断
                $vip_expired_userIds[] = $job['user_id'];
                continue;
            } else {
                $urls[] = $this->getExecuteUrl($job['user_id'], $job['do']);
            }
            Info::where('sysid','=','100')->inc('times',1)->update();
            Info::where('sysid','=','100')->update(['last' => date('Y-m-d H:i:s')]);
            Jobs::updateJobInfo($job['do'], $job['user_id'], [ // 更新任务执行信息
                'lastExecute' => date("Y-m-d H:i:s"),
                'nextExecute' =>  time() + $task['execute_rate'],
            ]);
        }
        if ($urls) $this->curl_mulit($urls);
        return resultJson(1000, '执行任务成功');
    }

    /**
     * 执行单个任务（runkey 校验）
     *
     * @param mixed $do            任务执行名
     *
     * @return mixed
     */
    public function execute($do)
    {
        if ($data = $this->consumeTaskToken('qq', $do)) {
            // 任务方法白名单：只允许任务表登记且已启用的方法名，并确认类中真实存在
            $allow = array_column(\app\index\model\Tasks::where('type', '=', 'qq')->where('state', '=', 1)->field('execute_name')->select()->toArray(), 'execute_name');
            if (!in_array($do, $allow, true) || !method_exists('qq\QHelper', $do)) {
                return resultJson(-1004, '任务方法不存在或未启用');
            }
            $qq = new qqAPI($data, $data);
            $execute = $qq->{$do}();
            if ($qq->cookiezt) {
                $account = Accounts::where('type', '=', 'qq')->where('user_id', '=', $data['uin'])->find();
                $user = Users::where('uid', '=', $account['uid'])->find();
                $update = $this->tryUpdateQQ(CredentialBox::unserializeAccount($account['data']) ?: array());
                if ($update == false) {
                    $this->accountInvalid('qq', $user, $data['uin']); // 账号失效处理
                }
            } else {
                // 优先记录结构化任务结果，旧接口 msg 为空也不能吞掉
                $this->logTaskResult('qq', $data['uin'], $do, $execute);
                if (empty($execute)) {
                    foreach ($qq->msg as $message) {
                        $this->logTaskResult('qq', $data['uin'], $do, $message);
                    }
                }
            }
        } else {
            return resultJson(-1001, 'RunKey Access Denied!');
        }
    }

    /**
     * 构造任务执行 URL（附带账号凭证与 runkey）
     *
     * @param mixed $user_id       平台账号 ID
     * @param mixed $do            任务执行名
     *
     * @return mixed
     */
    private function getExecuteUrl($user_id, $do)
    {
        return CronDispatch::url($user_id, $do, 'qq');
    }

    /**
     * 尝试通过自建云端更新 QQ 登录态
     *
     * @param mixed $account_info
     *
     * @return mixed
     */
    private function tryUpdateQQ($account_info)
    {
        // QQ 登录云端 API（自建服务后在后台配置 sys.qq_login_api）
        $url = config('sys.qq_login_api') ?: '';
        $data = [
            'url' => $_SERVER['HTTP_HOST'],
            'key' => config('sys.login_system_key'),
            'do' => 'update',
            'uin' => $account_info['uin'],
            'pwd' => $account_info['password'],
            'area' => $account_info['area'],
        ];
        if (!$url || !preg_match('#^https://#i', $url)) return false;
        $ret = get_curl($url, $data);
        $arr = json_decode($ret, true);
        if (isset($arr) && $arr['saveOK'] == 0) {
            $data = [
                'uin' => $account_info['uin'],
                'skey' => $arr['cookies']['skey'],
                'qzone_pskey' => $arr['cookies']['qzone_pskey'],
                'kg_pskey' => $arr['cookies']['kg_pskey'] ,
                'v_pskey' => $arr['cookies']['v_pskey'],
                'ti_pskey' => $arr['cookies']['ti_pskey'],
                'nickname' => get_qqname($account_info['uin']),
                'password' => $account_info['password'],
                'area' => $account_info['area'],
            ];
            Accounts::where('type', '=', 'qq')->where('user_id', '=', $account_info['uin'])->update([
                'data' => serialize(CredentialBox::encryptFields($data)),
                'state' => 1
            ]);
            $user = Accounts::where('type', '=', 'qq')->where('user_id', '=', $account_info['uin'])->find();
            $data = [
                'type' => 'qq',
                'user_id' => $user['user_id'],
                'do' => 'QQ自动更新',
                'response' => '自动更新QQ成功',
            ];
            TaskLogs::operateLog($data);
            return true;
        }
        return false;
    }

}