<?php

namespace app\cron\controller;

use app\service\CredentialBox;
use app\index\model\Accounts;
use app\index\model\Info;
use app\index\model\Jobs;
use app\index\model\TaskLogs;
use think\Exception;
use think\facade\Request;

class Task extends Common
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
        $sysid = 201;
        // interval 未配置或为 0 时按 5 处理，避免除零
        $interval = max(1, (int)config('sys.interval'));

        $nump = Jobs::where('state', '=', 1)->whereTime('nextExecute', '<=', time())->count('id');
        $xz = max(1, ceil($nump / $interval));
        // sysid=201 的记录全新安装不存在，取不到时按 0 次起步（不能直接下标 null）
        $shu = Info::where('sysid', '=', $sysid)->find();
        $times = $shu ? (int)$shu['times'] : 0;
        if (!$shu) {
            Info::create(['sysid' => $sysid, 'last' => date('Y-m-d H:i:s'), 'times' => 0]);
            $shu = Info::where('sysid', '=', $sysid)->find();
        }
        if ($times >= $xz) {
            $shu->times = 1;
            $shu->save();
            $times = 0;
        } else {
            $shu->times = $times + 1;
            $shu->save();
        }
        $times = $times * $interval;
        // Jobs 模型没有关联定义，with() 会抛 DbException；改为独立查询后自行组装
        $jobs = (new \app\index\model\Jobs)->where('type', '=', 'heybox')->where('state', '=', 1)->whereTime('nextExecute', '<=', time())->order('nextExecute', 'asc')->limit($times, $interval)->select()->toArray();
        $row = array();
        foreach ($jobs as $job) {
            $job['user'] = Users::where('uid', '=', $job['uid'])->find();
            $job['account'] = Accounts::where('type', '=', $job['type'])->where('user_id', '=', $job['user_id'])->find();
            $job['task'] = Tasks::where('type', '=', $job['type'])->where('execute_name', '=', $job['do'])->find();
            // 用户或任务定义缺失的记录直接跳过，避免后续 null offset
            if (empty($job['user']) || empty($job['task'])) {
                continue;
            }
            $row[] = $job;
        }
        $vip_expired_userIds = [];
        $urls = [];
        foreach ($row as $res) {
            if (in_array($res['user_id'], $vip_expired_userIds)) continue;
            if (($res['task']['vip'] ?? 0) == 1 && strtotime($res['user']['vip_end'] ?? '') < time()) {  // 仅 VIP 任务受会员过期影响
                $this->vipExpired($res['type'], $res['user']['uid'], $res['user_id']); // 会员过期处理
                // 将VIP过期的任务用户id放入一个数组，用于后续判断
                $vip_expired_userIds[] = $res['user_id'];
                continue;
            }
            if (empty($res['account'])) {
                continue;
            }
            $urls[] = $this->taskApi($res, $res['account']);
            Jobs::updateJobInfo($res['do'], $res['user_id'], [ // 更新任务执行信息
                'lastExecute' => date("Y-m-d H:i:s"),
                'nextExecute' => !empty($res['account']['timing']) ? (calc_next_execute($res['account']['timing']) ?: time()) : time() + (int)($res['task']['execute_rate'] ?? 86400),
            ]);
        }
        set_time_limit(0);
        ignore_user_abort(true);
        if (function_exists('fastcgi_finish_request')) {
            echo json_encode(['code' => 1001, 'message' => 'success in run' . date('Y-m-d H:i:s')]);
            fastcgi_finish_request();
            // fastcgi 模式下先返回响应再后台执行（只执行一次）
            if ($urls) $this->curl_mulit($urls);
            return;
        }
        if ($urls) $this->curl_mulit($urls);
        return resultJson(1000, 'success in run ' . date('Y-m-d H:i:s'));
    }

    /**
     * 任务 API：按任务类型拼装执行参数
     *
     * @param mixed $job           任务记录
     * @param mixed $account       账号信息
     *
     * @return mixed
     */
    public function taskApi($job, $account)
    {
        return \app\service\CronDispatch::url($job['user_id'], $job['do'], $job['type']);
    }
}
