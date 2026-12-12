<?php
declare (strict_types = 1);

namespace app\command;

use app\service\CredentialBox;
use app\index\model\Accounts;
use app\index\model\Info;
use app\index\model\Jobs;
use app\index\model\TaskLogs;
use app\index\model\Tasks;
use app\index\model\Users;
use think\console\Command;
use think\console\Input;
use qq\QHelper as qqAPI;
use think\console\input\Argument;
use think\console\input\Option;
use think\console\Output;

class Qq extends Command
{
    /**
     * 命令配置（ThinkPHP Console 自动调用）
     *
     * @return mixed
     */
    protected function configure()
    {
        // 指令配置
        $this->setName('qq')
            ->addArgument('interval', Argument::OPTIONAL, "执行任务数量", '100')
            ->setDescription('QQ类任务');
    }

    /**
     * 执行单个任务（runkey 校验）
     *
     * @param mixed $input 
     * @param mixed $output
     *
     * @return mixed
     */
    protected function execute(Input $input, Output $output)
    {
        $interval = trim($input->getArgument('interval'));
        $vip_expired_userIds = [];
        $jobs = Jobs::where([['type', '=', 'qq'], ['state', '=', 1], ['nextExecute', '<=', time()]])
            ->limit((int)$interval)
            ->select();
        foreach ($jobs as $job) {
            if (in_array($job['user_id'], $vip_expired_userIds)) continue;
            $user = Users::where('uid' , '=' , $job['uid'])->find();
            $task = Tasks::where('type', '=', 'qq')->where('execute_name', '=', $job['do'])->find();
            if ($task['vip'] == 1 && strtotime($user['vip_end'] ?? '') < time()) {  // 判断会员功能、用户会员是否过期
                $this->vipExpired('qq', $user['uid'], $job['user_id']); // 会员过期处理
                // 将VIP过期的任务用户id放入一个数组，用于后续判断
                $vip_expired_userIds[] = $job['user_id'];
                continue;
            }
            $account = Accounts::where('type', '=', 'qq')->where('user_id', '=', $job['user_id'])->find();
            if ($account == null) {
                Accounts::delById($job['user_id']);
                Jobs::delJob('qq', $job['user_id']);
                continue;
            }
            $account_info = CredentialBox::unserializeAccount($account['data']);
            if (!is_array($account_info) || empty($account_info)) {
                TaskLogs::operateExecuteLog('qq', $job['user_id'], $job['do'], '[失败] 账号数据异常，请重新添加账号');
                Jobs::where(['user_id' => $job['user_id'], 'do' => $job['do']])->update(['state' => 0]);
                continue;
            }
            $job_config = CredentialBox::unserializeAccount($job['data']);
            $do = new qqAPI($account_info, $job_config);
            $execute = $do->{$job['do']}();
            if ($do->cookiezt) {
                $account = Accounts::where('type', '=', 'qq')->where('user_id', '=', $job['user_id'])->find();
                $user = Users::where('uid', '=', $account['uid'])->find();
                $update = $this->tryUpdateQQ(CredentialBox::unserializeAccount($account['data']));
                if ($update == false) {
                    $this->accountInvalid('qq', $user, $job['user_id']); // 账号失效处理
                }
                break;
            } else {
                // QHelper 各任务均返回结构化结果，msg 恒为空：直接用返回值写日志
                TaskLogs::operateExecuteLog('qq', $job['user_id'], $job['do'], mark_task_result($execute));
            }
            Info::where('sysid','=','100')->inc('times',1)->update();
            Info::where('sysid','=','100')->update(['last' => date('Y-m-d H:i:s')]);
            Jobs::updateJobInfo($job['do'], $job['user_id'], [ // 更新任务执行信息
                'lastExecute' => date("Y-m-d H:i:s"),
                'nextExecute' => time() + (int)($task['execute_rate'] ?? 86400),
            ]);
        }
        $count = count($jobs);
        $output->writeln("成功执行 {$count} 条任务：" . date("Y-m-d H:i:s"));
    }
    
    /**
     * 会员过期处理：停用任务并记录日志/发邮件
     *
     * @param mixed $type          平台类型（netease/bilibili/...）
     * @param mixed $uid           用户 UID
     * @param mixed $user_id       平台账号 ID
     *
     * @return mixed
     */
    protected function vipExpired($type, $uid, $user_id)
    {
        Users::where('uid', '=', $uid)->update(['vip_start' => NULL, 'vip_end' => NULL]);
        Jobs::where('type', '=', $type)->where('user_id', '=', $user_id)->update(['state' => 0]);
        $data = [
            'type' => $type,
            'user_id' => $user_id,
            'do' => '系统提示',
            'response' => '会员过期，请开通会员后再试',
        ];
        TaskLogs::operateLog($data);
    }

    /**
     * 账号失效处理：停用账号与任务，记录日志/发邮件
     *
     * @param mixed $type          平台类型（netease/bilibili/...）
     * @param mixed $user          用户信息
     * @param mixed $user_id       平台账号 ID
     *
     * @return mixed
     */
    protected function accountInvalid($type, $user, $user_id)
    {
        Accounts::where('user_id', '=', $user_id)->update(['state' => 0,]);
        Jobs::where('user_id', '=', $user_id)->where('type', '=', $type)->update(['state' => -1]);
        // 账号失效留痕
        TaskLogs::operateExecuteLog($type, $user_id, '账号失效', '[失败] 账号登录态已失效，请更新账号');
        if (config('sys.mail_invalid') == 1) {
            $msg = get_mail_tempale(3, $user, 'QQ');
            $sub = config('web.webname') . ' - 失效提醒';
            send_mail($user['mail'] ?? '', $sub, $msg);
        }
    }

    /**
     * 尝试通过自建云端更新 QQ 登录态
     *
     * @param mixed $account_info
     *
     * @return mixed
     */
    protected function tryUpdateQQ($account_info)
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
