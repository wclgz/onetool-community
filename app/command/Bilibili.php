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
use bilibili\BiliHelper;
use think\console\input\Argument;
use think\console\input\Option;
use think\console\Output;

class Bilibili extends Command
{
    /**
     * 命令配置（ThinkPHP Console 自动调用）
     *
     * @return mixed
     */
    protected function configure()
    {
        // 指令配置
        $this->setName('bilibili')
            ->addArgument('interval', Argument::OPTIONAL, "执行任务数量", '100')
            ->setDescription('哔哩哔哩类任务');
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
        $jobs = Jobs::where([[['do', '<>', 'globalroom']], ['type', '=', 'bilibili'], ['state', '=', 1], ['nextExecute', '<=', time()]])
            ->limit((int)$interval)
            ->select();
        foreach ($jobs as $job) {
            if (in_array($job['user_id'], $vip_expired_userIds)) continue;
            $user = Users::where('uid', '=', $job['uid'])->find();
            // 用户或任务定义缺失时清理残留任务，避免 null offset
            if (!$user) {
                Jobs::delJob('bilibili', $job['user_id']);
                continue;
            }
            $task = Tasks::where('type', '=', 'bilibili')->where('execute_name', '=', $job['do'])->find();
            if (!$task) {
                Jobs::delJob('bilibili', $job['user_id']);
                continue;
            }
            if ($task['vip'] == 1 && strtotime($user['vip_end'] ?? '') < time()) {  // 判断会员功能、用户会员是否过期
                $this->vipExpired('bilibili', $user['uid'], $job['user_id']); // 会员过期处理
                // 将VIP过期的任务用户id放入一个数组，用于后续判断
                $vip_expired_userIds[] = $job['user_id'];
                continue;
            }
            $account = Accounts::where('type', '=', 'bilibili')->where('user_id', '=', $job['user_id'])->find();
            if ($account == null) {
                Accounts::delById($job['user_id']);
                Jobs::delJob('bilibili', $job['user_id']);
                continue;
            }
            $account_info = CredentialBox::unserializeAccount($account['data']);
            $job_config = CredentialBox::unserializeAccount($job['data']);
            if (!is_array($account_info) || empty($account_info['mid'])) {
                TaskLogs::operateExecuteLog('bilibili', $job['user_id'], $job['do'], '[失败] 账号数据异常，请重新添加账号');
                Jobs::where(['user_id' => $job['user_id'], 'do' => $job['do']])->update(['state' => 0]);
                continue;
            }
            $do = new BiliHelper($account_info['mid'], $account_info['mid_md5'] ?? '', $account_info['token'] ?? '', $account_info['csrf'] ?? '', $account_info['access_key'] ?? null, is_array($job_config) ? $job_config : array());
            $execute = $do->{$job['do']}();
            if ($do->cookiezt) {
                $user = Users::where('uid', '=', $account['uid'])->find();
                $this->accountInvalid('bilibili', $user, $job['user_id']); // 账号失效处理
                break;
            } else {
                $logMsg = is_array($execute) ? ($execute['message'] ?? '执行完成') : (string)$execute;
                TaskLogs::operateExecuteLog('bilibili', $job['user_id'], $job['do'], mark_task_result($execute)); // 写入运行日志
            }
            Info::where('sysid','=','100')->inc('times',1)->update();
            Info::where('sysid','=','100')->update(['last' => date('Y-m-d H:i:s')]);
            Jobs::updateJobInfo($job['do'], $job['user_id'], [ // 更新任务执行信息
                'lastExecute' => date("Y-m-d H:i:s"),
                'nextExecute' => !empty($account['timing']) ? calc_next_execute($account['timing']) : time() + (int)($task['execute_rate'] ?? 86400),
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
            $msg = get_mail_tempale(3, $user, '哔哩哔哩');
            $sub = config('web.webname') . ' - 失效提醒';
            send_mail($user['mail'] ?? '', $sub, $msg);
        }
    }
}
