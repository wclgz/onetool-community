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
use tieba\TiebaHelper;
use think\console\input\Argument;
use think\console\input\Option;
use think\console\Output;

class Tieba extends Command
{
    /**
     * 命令配置（ThinkPHP Console 自动调用）
     *
     * @return mixed
     */
    protected function configure()
    {
        // 指令配置
        $this->setName('tieba')
            ->addArgument('interval', Argument::OPTIONAL, "执行任务数量", '100')
            ->setDescription('百度贴吧类任务');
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
        $jobs = Jobs::where([['type', '=', 'tieba'], ['state', '=', 1], ['nextExecute', '<=', time()]])
            ->limit((int)$interval)
            ->select();
        foreach ($jobs as $job) {
            if (in_array($job['user_id'], $vip_expired_userIds)) continue;
            $user = Users::where('uid' , '=' , $job['uid'])->find();
            $task = Tasks::where('type', '=', 'tieba')->where('execute_name', '=', $job['do'])->find();
            if ($task['vip'] == 1 && $user && strtotime($user['vip_end'] ?? '') < time()) {  // 判断会员功能、用户会员是否过期
                $this->vipExpired('tieba', $user['uid'], $job['user_id']); // 会员过期处理
                // 将VIP过期的任务用户id放入一个数组，用于后续判断
                $vip_expired_userIds[] = $job['user_id'];
                continue;
            }
            $account = Accounts::where('type', '=', 'tieba')->where('user_id', '=', $job['user_id'])->find();
            if ($account == null) {
                Accounts::delById($job['user_id']);
                Jobs::delJob('tieba', $job['user_id']);
                continue;
            }
            $account_info = CredentialBox::unserializeAccount($account['data']);
            if (!is_array($account_info) || empty($account_info)) {
                TaskLogs::operateExecuteLog('tieba', $job['user_id'], $job['do'], '[失败] 账号数据异常，请重新添加账号');
                Jobs::where(['user_id' => $job['user_id'], 'do' => $job['do']])->update(['state' => 0]);
                continue;
            }
            $jobConfig = $job['data'] ? CredentialBox::unserializeAccount($job['data']) : array();
            $do = new TiebaHelper($account_info, is_array($jobConfig) ? $jobConfig : array());
            $execute = $do->{$job['do']}();
            if ($do->cookiezt) {
                $account = Accounts::where('type', '=', 'tieba')->where('user_id', '=', $job['user_id'])->find();
                $user = Users::where('uid', '=', $account['uid'])->find();
                $this->accountInvalid('tieba', $user, $job['user_id']); // 账号失效处理
                break;
            } else {
                // 与 cron 路径使用同一标记规则
                TaskLogs::operateExecuteLog('tieba', $job['user_id'], $job['do'], mark_task_result($execute));
                if (empty($execute)) {
                    foreach ($do->msg as $message) {
                        TaskLogs::operateExecuteLog('tieba', $job['user_id'], $job['do'], mark_task_result($message));
                    }
                }
            }
            Info::where('sysid','=','100')->inc('times',1)->update();
            Info::where('sysid','=','100')->update(['last' => date('Y-m-d H:i:s')]);
            Jobs::updateJobInfo($job['do'], $job['user_id'], [ // 更新任务执行信息
                'lastExecute' => date("Y-m-d H:i:s"),
                'nextExecute' => !empty($account['timing']) ? (calc_next_execute($account['timing']) ?: time()) : time() + (int)($task['execute_rate'] ?? 86400),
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
            $msg = get_mail_tempale(3, $user, '百度贴吧');
            $sub = config('web.webname') . ' - 失效提醒';
            send_mail($user['mail'] ?? '', $sub, $msg);
        }
    }
}
