<?php

namespace app\cron\controller;

use app\service\CronDispatch;
use app\service\CredentialBox;

use app\index\model\Accounts;
use app\index\model\TaskLogs;
use app\index\model\Jobs;
use app\index\model\Users;
use app\index\model\Weblist;
use mail\PHPMailer\Exception;
use mail\PHPMailer\PHPMailer;
use think\facade\Config;
use think\facade\Db;
use think\facade\Request;

class Common
{
    /**
     * 会员过期处理：停用任务并记录日志/发邮件
     *
     * @param mixed $type          平台类型（netease/bilibili/...）
     * @param mixed $uid           用户 UID
     * @param mixed $user_id       平台账号 ID
     *
     * @return mixed
     */
    public function vipExpired($type, $uid, $user_id)
    {
        $web_id = Users::where('uid', '=', $uid)->value('web_id');
        Users::where('uid', '=', $uid)->where('web_id', '=', $web_id)->update(['vip_start' => NULL, 'vip_end' => NULL]);
        Jobs::where('type', '=', $type)->where('user_id', '=', $user_id)->where('uid', '=', $uid)->where('zid', '=', WEB_ID)->update(['state' => 0]);
        $zid = Jobs::where('type', '=', $type)->where('user_id', '=', $user_id)->value('zid');
        $data = [
            'type' => $type,
            'user_id' => $user_id,
            'do' => '系统提示',
            'response' => '会员过期，请开通会员后再试',
        ];
        TaskLogs::operateLog($data);
        if (config('sys.mail_invalid') == 1) {
            $user = Users::getByUid($uid);
            if (!$user) { return; }
            $msg = $this->get_mail_tempale(4, $user, null, $zid);
            $sub = '会员过期通知';
            $this->send_mail($user['mail'] ?? '', $sub, $msg, $zid);
        }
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
    public function accountInvalid($type, $user, $user_id)
    {
        $name = match ($type) {
            'netease' => '网易云音乐',
            'bilibili' => '哔哩哔哩',
            'iqiyi' => '爱奇艺',
            'qq' => 'QQ',
            'sport' => '小米运动',
            'tieba' => '百度贴吧',
            'mihoyo' => '米游社',
            'heybox' => '小黑盒',
            'epic' => 'Epic',
        };
        $owned = Accounts::where('user_id', '=', $user_id)->where('type', '=', $type)->where('zid', '=', WEB_ID)->find();
        if (!$owned) return;
        // 同一账号已经停用时只保留一次失效记录，避免每次调度重复发信。
        if ((int)$owned['state'] === 0) return;
        Accounts::where('id', '=', $owned['id'])->where('zid', '=', WEB_ID)->update(['state' => 0]);
        Jobs::where('user_id', '=', $user_id)->where('zid', '=', WEB_ID)
            ->where('state', '=', 1)
            ->where('type', '=', $type)
            ->update(['state' => -1]); // state -1 代表账号失效
        // 账号失效也要留痕，否则用户看不到为什么任务不跑了
        TaskLogs::operateExecuteLog($type, $user_id, '账号失效', '[失败] 账号登录态已失效，请更新账号');
        $zid = Jobs::where('type', '=', $type)->where('user_id', '=', $user_id)->value('zid');
        if (config('sys.mail_invalid') == 1) {
            $msg = $this->get_mail_tempale(3, $user, $name, $zid);
            $sub = '失效提醒';
            $this->send_mail($user['mail'] ?? '', $sub, $msg, $zid);
        }
    }


    /**
     * 统一任务执行日志
     *
     * 在 message 前加 [成功]/[失败] 标记，避免只凭文字猜测结果；
     * 对返回值结构做保护（message 缺失时留空而非报错）。
     *
     * @param string $type     平台类型
     * @param string $user_id  账号 ID
     * @param string $do       任务 execute_name
     * @param mixed  $result   任务方法返回值（数组或字符串）
     * @return void
     */
    protected function logExecute($type, $user_id, $do, $result)
    {
        // 标记规则统一走全局函数，与 CLI 调度保持一致
        TaskLogs::operateExecuteLog($type, $user_id, $do, mark_task_result($result));
    }

    /** 记录失败任务的短期重试；账号失效仍由 accountInvalid 明确停用。 */
    protected function logTaskResult($type, $userId, $do, $result)
    {
        $marked = mark_task_result($result);
        $this->logExecute($type, $userId, $do, $result);
        if (strpos($marked, '[失败]') === 0) {
            $delay = max(300, (int)config('sys.reExecute_time') ?: 300);
            Jobs::where('user_id', '=', $userId)->where('do', '=', $do)->where('zid', '=', WEB_ID)->where('state', '=', 1)
                ->update(['nextExecute' => time() + $delay]);
        }
    }

    /** 消费一次性令牌，并从数据库读取凭据，禁止 URL 传 Cookie/密码。 */
    protected function consumeTaskToken($type, $do)
    {
        $userId = (string)($_GET['user_id'] ?? '');
        $token = (string)($_GET['token'] ?? '');
        if (!CronDispatch::consume($token, $userId, $do)) return false;
        $job = Jobs::where('user_id', '=', $userId)->where('do', '=', $do)->where('zid', '=', WEB_ID)->find();
        if (!$job) return false;
        // Epic 等纯通知任务没有第三方平台账号，凭据可以为空，但任务仍须属于本站。
        $account = Accounts::where('type', '=', $type)->where('user_id', '=', $userId)->where('zid', '=', WEB_ID)->find();
        if (!$account && !in_array($type, ['epic'], true)) return false;
        $accountInfo = $account ? CredentialBox::unserializeAccount($account['data']) : [];
        $jobConfig = CredentialBox::unserializeAccount($job['data']);
        if (!$accountInfo && !in_array($type, ['epic'], true)) return false;
        $accountInfo['user_id'] = $userId;
        return array_merge($accountInfo, $jobConfig);
    }

    /**
     * 发送 HTTP 请求
     *
     * @param mixed $url           请求地址
     *
     * @return mixed
     */
    public function curl($url)
    {
        $curl = curl_init();
        $url_arr = parse_url($url);
        // 本机调度强制走 127.0.0.1 回环（Host 头保留原域名），凭证不出对外通道
        if ((config('sys.local_cron') == 1 || config('sys.local_cron') === null) && isset($url_arr['host']) && $url_arr['host'] === $_SERVER['HTTP_HOST']) {
            $url = str_replace('http://' . $_SERVER['HTTP_HOST'] . '/', 'http://127.0.0.1/', $url);
            $url = str_replace('https://' . $_SERVER['HTTP_HOST'] . '/', 'https://127.0.0.1/', $url);
            curl_setopt($curl, CURLOPT_HTTPHEADER, array('Host: ' . $_SERVER['HTTP_HOST']));
        }
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($curl, CURLOPT_TIMEOUT, 1);
        curl_setopt($curl, CURLOPT_NOBODY, 1);
        curl_setopt($curl, CURLOPT_NOSIGNAL, true);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($curl, CURLOPT_AUTOREFERER, 1);
        curl_setopt($curl, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; WOW64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/42.0.2311.152 Safari/537.36');
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);
        $ret = curl_exec($curl);
        curl_close($curl);
        return $ret;
    }

    /**
     * 并发请求多个 URL
     *
     * @param mixed $urls
     *
     * @return mixed
     */
    public function curl_mulit($urls)
    {
        // 创建批处理cURL句柄
        $mh = curl_multi_init();
        foreach ($urls as $i => $url) {
            // 创建一对cURL资源
            $conn[$i] = curl_init();

            $url_arr = parse_url($url);
            // 本机调度：目标就是本站时强制走 127.0.0.1 回环，凭证不经过对外的 HTTP 明文通道
            if((config('sys.local_cron') == 1 || config('sys.local_cron') === null) && isset($url_arr['host']) && $url_arr['host'] === $_SERVER['HTTP_HOST']){
                $url=str_replace('http://'.$_SERVER['HTTP_HOST'].'/','http://127.0.0.1/',$url);
                $url=str_replace('https://'.$_SERVER['HTTP_HOST'].'/','https://127.0.0.1/',$url);
                curl_setopt($conn[$i], CURLOPT_HTTPHEADER, array('Host: '.$_SERVER['HTTP_HOST']));
            }
            // 设置URL和相应的选项
            //ua
            curl_setopt($conn[$i], CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 6.1; WOW64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/40.0.2214.93 Safari/537.36');
            //ssl验证
            curl_setopt($conn[$i], CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($conn[$i], CURLOPT_SSL_VERIFYHOST, 2);
            curl_setopt($conn[$i], CURLOPT_URL, $url);
            curl_setopt($conn[$i], CURLOPT_HEADER, 0);
            curl_setopt($conn[$i], CURLOPT_RETURNTRANSFER, 1);
            curl_setopt($conn[$i], CURLOPT_TIMEOUT, 10);
            //302跳转
            curl_setopt($conn[$i], CURLOPT_FOLLOWLOCATION, 0);
            // 增加句柄
            curl_multi_add_handle($mh, $conn[$i]);
        }
        $active = null;
        //防卡死写法：执行批处理句柄
        do {
            $mrc = curl_multi_exec($mh, $active);
        } while ($mrc == CURLM_CALL_MULTI_PERFORM);
        while ($active && $mrc == CURLM_OK) {
            if (curl_multi_select($mh) != -1) {
                do {
                    $mrc = curl_multi_exec($mh, $active);
                } while ($mrc == CURLM_CALL_MULTI_PERFORM);
            }
        }
        foreach ($urls as $i => $url) {
            //获取当前解析的cURL的相关传输信息
            $info = curl_multi_info_read($mh);
            //获取请求头信息
            $heards = curl_getinfo($conn[$i]);
            //获取输出的文本流
            $res[$i] = curl_multi_getcontent($conn[$i]);
            // 移除curl批处理句柄资源中的某个句柄资源
            curl_multi_remove_handle($mh, $conn[$i]);
            //关闭cURL会话
            curl_close($conn[$i]);
        }
        //关闭全部句柄
        curl_multi_close($mh);
        return $res;
    }

    /**
     * 发送邮件
     *
     * @param mixed $to 
     * @param mixed $sub
     * @param mixed $msg           消息
     * @param mixed $zid           站点 ID
     *
     * @return mixed
     */
    public function send_mail($to, $sub, $msg, $zid)
    {
        $config = [];
        $web  = Weblist::where('web_id', '=', $zid)->find();
        if (!$web || empty($web['prefix'])) {
            return false;
        }
        $res = Db::table($web['prefix'] . 'configs')->select()->toArray();
        foreach ($res as $k => $v) {
            $config = array_merge($config, array($res[$k]['k'] => $res[$k]['v']));
        }
        $mail_configs = [
            'mail_smtp' => $config['mail_smtp'] ?? '',
            'mail_name' => $config['mail_name'] ?? '',
            'mail_pwd' => $config['mail_pwd'] ?? '',
            'mail_port' => $config['mail_port'] ?? 465,
        ];
        if (empty($mail_configs['mail_smtp']) || empty($mail_configs['mail_name']) || empty($mail_configs['mail_pwd'])) {
            return false;
        }
        $mail = new PHPMailer(true);
        try {
            //Server settings
            $mail->SMTPDebug = -1;                      //Enable verbose debug output
            $mail->isSMTP();                                            //Send using SMTP
            $mail->Host       = $mail_configs['mail_smtp'];                     //Set the SMTP server to send through
            $mail->SMTPAuth   = true;                                   //Enable SMTP authentication
            $mail->Username   = $mail_configs['mail_name'];                     //SMTP username
            $mail->Password   = $mail_configs['mail_pwd'];                               //SMTP password
            $mail->SMTPSecure = (int)$mail_configs['mail_port'] === 465 ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = $mail_configs['mail_port'];                                    //TCP port to connect to; use 587 if you have set `SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS`

            //Recipients
            $mail->setFrom($mail_configs['mail_name'], $mail_configs['mail_name']);
            $mail->addAddress($to, $web['webname']);     //Add a recipient

            //Content
            $mail->isHTML(true);                                  //Set email format to HTML
            $mail->Subject = $web['webname'] . ' - ' . $sub;
            $mail->Body    = $msg;

            $mail->send();
            return true;
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * 获取邮件模板
     *
     * @param mixed $type          平台类型（netease/bilibili/...）
     * @param mixed $user          用户信息
     * @param mixed $pamars
     * @param mixed $zid           站点 ID
     *
     * @return mixed
     */
    private function get_mail_tempale($type, $user, $pamars, $zid)
    {
        $web  = Weblist::where('web_id', '=', $zid)->find();
        if (!$web) { return ''; }
        if ($type == 3) { // 状态失效
            return "<div id=\"cTMail-Wrap\" style=\"box-sizing:border-box;text-align:center;min-width:320px; max-width:660px; border:1px solid #f6f6f6; background-color:#f7f8fa; margin:auto; padding:20px 0 30px; font-family:&#39;helvetica neue&#39;,PingFangSC-Light,arial,&#39;hiragino sans gb&#39;,&#39;microsoft yahei ui&#39;,&#39;microsoft yahei&#39;,simsun,sans-serif\">
    <div class=\"main-content\" style=\"\">
        <table style=\"width:100%;font-weight:300;margin-bottom:10px;border-collapse:collapse\">
            <tbody>
            <tr style=\"font-weight:300\">
                <td style=\"width:3%;max-width:30px;\"></td>
                <td style=\"max-width:600px;\">
                    <p style=\"height:2px;background-color: #00a4ff;border: 0;font-size:0;padding:0;width:100%;margin-top:20px;\"></p>
                    <div id=\"cTMail-inner\" style=\"background-color:#fff; padding:23px 0 20px;box-shadow: 0px 1px 1px 0px rgba(122, 55, 55, 0.2);text-align:left;\">
                        <table style=\"width:100%;font-weight:300;margin-bottom:10px;border-collapse:collapse;text-align:left;\">
                            <tbody>
                            <tr style=\"font-weight:300\">
                                <td style=\"width:3.2%;max-width:30px;\"></td>
                                <td style=\"max-width:480px;text-align:left;\">
                                    <h1 id=\"cTMail-title\" style=\"font-weight:bold;font-size:20px; line-height:36px; margin:0 0 16px;\">" . $web['webname'] . " - 邮件提醒</h1>
                                    <p id=\"cTMail-userName\" style=\"font-size:14px;color:#333; line-height:24px; margin:0;\">尊敬的：" . $user['nickname'] . "，您好！</p>
                                    <p class=\"cTMail-content\" style=\"font-size: 14px; color: rgb(51, 51, 51); line-height: 24px; margin: 6px 0px 0px; word-wrap: break-word; word-break: break-all;\">这封信是由" . $web['webname'] . "（" . $web['domain'] . "）发送的。</p>
                                    <p class=\"cTMail-content\" style=\"font-size: 14px; color: rgb(51, 51, 51); line-height: 24px; margin: 6px 0px 0px; word-wrap: break-word; word-break: break-all;\">您在我们网站挂机的 ". $pamars ." 账号状态已失效，请及时更新，<a href=\"".request()->scheme()."://".$web['domain']."\" target=\"_blank\">点我前往更新</a></p>
                                    <p class=\"cTMail-content\" style=\"font-size: 14px; color: rgb(51, 51, 51); line-height: 24px; margin: 6px 0px 0px; word-wrap: break-word; word-break: break-all;\">失效时间：" . date('Y-m-d H:i:s') . ",</p>
                                   <br/>
                                    </p>
                                    <dl style=\"font-size: 14px; color: rgb(51, 51, 51); line-height: 18px;\">
                                        <dd style=\"margin: 0px 0px 6px; padding: 0px; font-size: 12px; line-height: 22px;\"><p id=\"cTMail-sender\" style=\"font-size: 14px; line-height: 26px; word-wrap: break-word; word-break: break-all; margin-top: 32px;\">此致 <br  />
                                            <strong>" . $web['webname'] . "</strong></p>
                                        </dd>
                                    </dl>
                                </td>
                                <td style=\"width:3.2%;max-width:30px;\"></td>
                            </tr>
                            </tbody>
                        </table>
                    </div>
                </td>
            </tr>
            </tbody>
        </table>
    </div>
</div>";
        } elseif ($type == 4) { // 会员过期
            return "<div id=\"cTMail-Wrap\" style=\"box-sizing:border-box;text-align:center;min-width:320px; max-width:660px; border:1px solid #f6f6f6; background-color:#f7f8fa; margin:auto; padding:20px 0 30px; font-family:&#39;helvetica neue&#39;,PingFangSC-Light,arial,&#39;hiragino sans gb&#39;,&#39;microsoft yahei ui&#39;,&#39;microsoft yahei&#39;,simsun,sans-serif\">
    <div class=\"main-content\" style=\"\">
        <table style=\"width:100%;font-weight:300;margin-bottom:10px;border-collapse:collapse\">
            <tbody>
            <tr style=\"font-weight:300\">
                <td style=\"width:3%;max-width:30px;\"></td>
                <td style=\"max-width:600px;\">
                    <p style=\"height:2px;background-color: #00a4ff;border: 0;font-size:0;padding:0;width:100%;margin-top:20px;\"></p>
                    <div id=\"cTMail-inner\" style=\"background-color:#fff; padding:23px 0 20px;box-shadow: 0px 1px 1px 0px rgba(122, 55, 55, 0.2);text-align:left;\">
                        <table style=\"width:100%;font-weight:300;margin-bottom:10px;border-collapse:collapse;text-align:left;\">
                            <tbody>
                            <tr style=\"font-weight:300\">
                                <td style=\"width:3.2%;max-width:30px;\"></td>
                                <td style=\"max-width:480px;text-align:left;\">
                                    <h1 id=\"cTMail-title\" style=\"font-weight:bold;font-size:20px; line-height:36px; margin:0 0 16px;\">" . $web['webname'] . " - 邮件提醒</h1>
                                    <p id=\"cTMail-userName\" style=\"font-size:14px;color:#333; line-height:24px; margin:0;\">尊敬的：" . $user['nickname'] . "，您好！</p>
                                    <p class=\"cTMail-content\" style=\"font-size: 14px; color: rgb(51, 51, 51); line-height: 24px; margin: 6px 0px 0px; word-wrap: break-word; word-break: break-all;\">这封信是由" . $web['webname'] . "（" . $web['domain'] . "）发送的。</p>
                                    <p class=\"cTMail-content\" style=\"font-size: 14px; color: rgb(51, 51, 51); line-height: 24px; margin: 6px 0px 0px; word-wrap: break-word; word-break: break-all;\">您在我们网站开通的会员已经过期，部分功能可能无法正常运行。<a href=\"".request()->scheme()."://".$web['domain']."\" target=\"_blank\">点我前往续费</a></p>
                                    <p class=\"cTMail-content\" style=\"font-size: 14px; color: rgb(51, 51, 51); line-height: 24px; margin: 6px 0px 0px; word-wrap: break-word; word-break: break-all;\">过期时间：" . date('Y-m-d H:i:s') . ",</p>
                                   <br/>
                                    </p>
                                    <dl style=\"font-size: 14px; color: rgb(51, 51, 51); line-height: 18px;\">
                                        <dd style=\"margin: 0px 0px 6px; padding: 0px; font-size: 12px; line-height: 22px;\"><p id=\"cTMail-sender\" style=\"font-size: 14px; line-height: 26px; word-wrap: break-word; word-break: break-all; margin-top: 32px;\">此致 <br  />
                                            <strong>" . $web['webname'] . "</strong></p>
                                        </dd>
                                    </dl>
                                </td>
                                <td style=\"width:3.2%;max-width:30px;\"></td>
                            </tr>
                            </tbody>
                        </table>
                    </div>
                </td>
            </tr>
            </tbody>
        </table>
    </div>
</div>";
        }
    }
}