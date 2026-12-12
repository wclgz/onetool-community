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
use bilibili\BiliHelper;
use Exception;
use think\facade\Request;

class Bilibili extends Common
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
        $jobs = Jobs::getUnexecutedList('bilibili', [['do', '<>', 'globalroom']]); // 获取未执行任务列表
        if (count($jobs) == 0) {
            return resultJson(-1002, '没有要执行的任务');
        }
        foreach ($jobs as $job) {
            if (in_array($job['user_id'], $vip_expired_userIds)) continue;
            $user = Users::where('uid' , '=' , $job['uid'])->find();
            if($user == null){
                Jobs::delJob('bilibili',$job['user_id']);
                continue;
            }
            $task = Tasks::where('type', '=', 'bilibili')->where('execute_name', '=', $job['do'])->find();
            $account = Accounts::where('type', '=', 'bilibili')->where('user_id', '=', $job['user_id'])->find();
            if ($account == null) {
                Accounts::delById($job['user_id']);
                Jobs::delJob('bilibili',$job['user_id']);
                continue;
            }
            if ($task['vip'] == 1 && strtotime($user['vip_end'] ?? '') < time()) {  // 判断会员功能、用户会员是否过期
                $this->vipExpired('bilibili', $user['uid'], $job['user_id']); // 会员过期处理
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
                'nextExecute' => !empty($account['timing']) ? (calc_next_execute($account['timing']) ?: time()) : time() + $task['execute_rate'],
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
        if ($data = $this->consumeTaskToken('bilibili', $do)) {
            // 任务方法白名单：只允许任务表登记且已启用的方法名，并确认类中真实存在
            $allow = array_column(\app\index\model\Tasks::where('type', '=', 'bilibili')->where('state', '=', 1)->field('execute_name')->select()->toArray(), 'execute_name');
            if (!in_array($do, $allow, true) || !method_exists('bilibili\BiliHelper', $do)) {
                return resultJson(-1004, '任务方法不存在或未启用');
            }
            $bilibili = new BiliHelper($data['mid'] ?? '', $data['mid_md5'] ?? '', $data['token'] ?? '', $data['csrf'] ?? '', $data['access_key'] ?? null, $data); // 实例化 BiliHelper

            $execute = $bilibili->{$do}();
            if ($bilibili->cookiezt) {
                $account = Accounts::where('type', '=', 'bilibili')->where('user_id', '=', $data['mid'])->find();
                $user = Users::where('uid', '=', $account['uid'])->find();
                $this->accountInvalid('bilibili', $user, $data['mid']); // 账号失效处理
            } else {
                $this->logTaskResult('bilibili', $data['mid'], $do, $execute); // 写入运行日志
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
        return CronDispatch::url($user_id, $do, 'bilibili');
    }

}