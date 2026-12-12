<?php
/**
 * OneTool - 多平台云任务工具（ThinkPHP 6.0.12LTS）
 * 本文件为 OneTool 项目自有代码，遵循 MIT 许可证发布。
 * 完整协议见项目根目录 LICENSE-MIT 文件，适用范围见 NOTICE.md。
 */

use mail\PHPMailer\PHPMailer;
use think\facade\View;

/**
 * 全局助手函数库
 *
 * 集中存放模板与控制器共用的工具函数：响应封装、HTTP 请求、
 * IP 归属、VIP/配额换算、邮件发送、随机串、缓存读写等。
 */

if (!function_exists('resultView')) {
    /**
     * 返回提示页视图
     *
     * @param string      $message 提示内容
     * @param string|null $url     跳转地址
     * @return \think\response\View
     */
    function resultView($message, $url = null)
    {
        return view('common/alert', array('msg' => $message, 'url' => $url));
    }
}

if (!function_exists('resultJson')) {
    /**
     * 返回 JSON 响应（中文不转义）
     *
     * @param int         $code    状态码
     * @param string      $message 提示内容
     * @param mixed       $data    业务数据
     * @return \think\response\Json
     */
    function resultJson($code, $message, $data = null)
    {
        $result = array(
            'code' => $code,
            'message' => $message,
            'data' => $data,
        );
        return \think\Response::create($result, 'json')
            ->options(array('json_encode_param' => JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }
}

if (!function_exists('resultArray')) {
    /**
     * 返回数组结构（供内部组装）
     *
     * @param int    $code
     * @param string $message
     * @param mixed  $data
     * @return array
     */
    function resultArray($code, $message, $data = null)
    {
        return array(
            'code' => $code,
            'message' => $message,
            'data' => $data,
        );
    }
}

if (!function_exists('get_curl')) {
    /**
     * 统一 HTTP 请求入口（curl 封装）
     *
     * 支持 GET/POST、自定义 Cookie/请求头/Referer，返回响应体。
     *
     * @param string     $url      请求地址
     * @param mixed      $post     POST 数据（0/空 = GET）
     * @param int|string $referer  Referer（1 = 默认 QQ 空间地址，也可传完整 URL）
     * @param string     $cookie   Cookie
     * @param array      $header   额外请求头
     * @param int        $ua       UA 类型（暂未使用，保留签名兼容）
     * @param int        $nobaody  是否丢弃响应体
     * @return string 响应体
     */
    function get_curl($url, $post = 0, $referer = 0, $cookie = 0, $header = 0, $ua = 0, $nobaody = 0)
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_HEADER, $nobaody ? 1 : 0);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_ENCODING, 'gzip');

        // Referer：1 表示用默认值，也可直接传 URL
        if ($referer === 1) {
            curl_setopt($ch, CURLOPT_REFERER, 'http://m.qzone.com/infocenter?g_f=');
        } elseif (!empty($referer)) {
            curl_setopt($ch, CURLOPT_REFERER, $referer);
        }

        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Linux; Android 4.4.2; NoxW Build/KOT49H) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/30.0.0.0 Mobile Safari/537.36');

        // 请求头
        $headers = array(
            'Accept: */*',
            'Accept-Encoding: gzip,deflate,sdch',
            'Accept-Language: zh-CN,zh;q=0.8',
            'Connection: close',
        );
        if (!empty($header) && is_array($header)) {
            $headers = array_merge($headers, $header);
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        if (!empty($post)) {
            curl_setopt($ch, CURLOPT_POST, 1);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
        }
        if (!empty($cookie)) {
            curl_setopt($ch, CURLOPT_COOKIE, $cookie);
        }

        $response = curl_exec($ch);
        curl_close($ch);
        return $response;
    }
}

if (!function_exists('curl_get')) {
    /**
     * 简易 GET 请求（默认移动端 QQ 浏览器 UA）
     *
     * @param string $url 请求地址
     * @return string 响应体
     */
    function curl_get($url)
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_HEADER, 0);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Linux; U; Android 4.4.1; zh-cn; R815T Build/JOP40D) AppleWebKit/533.1 (KHTML, like Gecko)Version/4.0 MQQBrowser/4.5 Mobile Safari/533.1');
        $response = curl_exec($ch);
        curl_close($ch);
        return $response;
    }
}

if (!function_exists('get_ip_city')) {
    /**
     * 查询 IP 归属地（太平洋电脑网接口）
     *
     * @param string $ip IP 地址
     * @return array 归属信息（含 pro/city 等字段）
     */
    function get_ip_city($ip)
    {
        $url = 'https://whois.pconline.com.cn/ipJson.jsp?json=true&ip=' . $ip;
        $response = curl_get($url);
        $data = json_decode($response, true);
        return is_array($data) ? $data : array();
    }
}

if (!function_exists('real_ip')) {
    /**
     * 获取客户端真实 IP（逐级取代理头）
     *
     * @return string IP 地址（取不到返回 0.0.0.0）
     */
    function real_ip()
    {
        $ip = false;
        if (isset($_SERVER['REMOTE_ADDR']) && preg_match('/^([0-9]{1,3}\.){3}[0-9]{1,3}$/', $_SERVER['REMOTE_ADDR'])) {
            $ip = $_SERVER['REMOTE_ADDR'];
        } elseif (isset($_SERVER['HTTP_X_FORWARDED_FOR']) && preg_match('/^([0-9]{1,3}\.){3}[0-9]{1,3}$/', $_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ip = $_SERVER['HTTP_X_FORWARDED_FOR'];
        } elseif (isset($_SERVER['HTTP_CLIENT_IP']) && preg_match('/^([0-9]{1,3}\.){3}[0-9]{1,3}$/', $_SERVER['HTTP_CLIENT_IP'])) {
            $ip = $_SERVER['HTTP_CLIENT_IP'];
        } elseif (isset($_SERVER['HTTP_CF_CONNECTING_IP']) && preg_match('/^([0-9]{1,3}\.){3}[0-9]{1,3}$/', $_SERVER['HTTP_CF_CONNECTING_IP'])) {
            $ip = $_SERVER['HTTP_CF_CONNECTING_IP'];
        } elseif (isset($_SERVER['HTTP_X_REAL_IP']) && preg_match('/^([0-9]{1,3}\.){3}[0-9]{1,3}$/', $_SERVER['HTTP_X_REAL_IP'])) {
            $ip = $_SERVER['HTTP_X_REAL_IP'];
        }
        return $ip ?: '0.0.0.0';
    }
}

if (!function_exists('get_qqname')) {
    /**
     * 取 QQ 昵称（QQ 空间头像接口，GBK 转 UTF-8）
     *
     * @param string $qq QQ 号
     * @return string 昵称
     */
    function get_qqname($qq)
    {
        $url = 'https://r.qzone.qq.com/fcg-bin/cgi_get_portrait.fcg?uins=' . $qq;
        $response = get_curl($url);
        // 返回格式：_Callback({"uin":["头像URL","昵称",...]});
        if (preg_match('/_Callback\s*\((.*)\)\s*;?\s*$/s', $response, $m)) {
            $data = json_decode(trim($m[1]), true);
            if (isset($data[$qq][1])) {
                return mb_convert_encoding($data[$qq][1], 'UTF-8', 'GBK');
            }
        }
        return '';
    }
}


if (!function_exists('hide_phone')) {
    /**
     * 隐藏手机号中间 4 位
     *
     * @param string $number 手机号
     * @return string
     */
    function hide_phone($number)
    {
        return str_replace(substr($number, 3, 4), '****', $number);
    }
}

if (!function_exists('is_Vip_Month')) {
    /**
     * VIP 商品 ID → 月数
     *
     * @param int $int 商品规格
     * @return int 月数
     */
    function is_Vip_Month($int)
    {
        $map = array(1 => 1, 2 => 3, 3 => 6, 4 => 12);
        return isset($map[$int]) ? $map[$int] : 1;
    }
}

if (!function_exists('is_Vip_Day')) {
    /**
     * VIP 商品 ID → 天数
     *
     * @param int $int 商品规格
     * @return int 天数
     */
    function is_Vip_Day($int)
    {
        $map = array(1 => 30, 2 => 90, 3 => 180, 4 => 365);
        return isset($map[$int]) ? $map[$int] : 30;
    }
}

if (!function_exists('is_Trial_Vip_Day')) {
    /**
     * 体验 VIP 商品 ID → 天数
     *
     * @param int $int 商品规格
     * @return int 天数
     */
    function is_Trial_Vip_Day($int)
    {
        $map = array(5 => 3, 6 => 7);
        return isset($map[$int]) ? $map[$int] : 0;
    }
}

if (!function_exists('is_Quota_Num')) {
    /**
     * 配额商品 ID → 配额数
     *
     * @param int $int 商品规格
     * @return int 配额数
     */
    function is_Quota_Num($int)
    {
        $map = array(1 => 1, 2 => 3, 3 => 5, 4 => 10);
        return isset($map[$int]) ? $map[$int] : 1;
    }
}

if (!function_exists('is_Agent_Name')) {
    /**
     * 代理等级 ID → 名称
     *
     * @param int $int 等级
     * @return string
     */
    function is_Agent_Name($int)
    {
        if ($int == 1) return '银牌代理';
        if ($int == 2) return '金牌代理';
        if ($int == 3) return '钻石代理';
        return '不是代理';
    }
}


if (!function_exists('is_Site_Day')) {
    /**
     * 站群到期日比较
     *
     * @param string $int 到期日（Y-m-d）
     * @return bool 是否未到期
     */
    function is_Site_Day($int)
    {
        return date('Y-m-d') <= $int;
    }
}

if (!function_exists('is_Dg_type')) {
    /**
     * 代购类型标识 → 中文名
     *
     * @param string $name 类型标识
     * @return string
     */
    function is_Dg_type($name)
    {
        if ($name == 'all') return '全套';
        if ($name == 'player') return '加速';
        if ($name == 'sign') return '拓展';
        return $name;
    }
}

if (!function_exists('is_Dg_month')) {
    /**
     * 代购月数 → 中文描述
     *
     * @param int $int 月数（-1 = 永久）
     * @return string
     */
    function is_Dg_month($int)
    {
        $map = array(1 => '月度(1个月)', 3 => '季度(3个月)', 6 => '半年度(6个月)', 12 => '年度(12个月)', -1 => '永久');
        return isset($map[$int]) ? $map[$int] : '永久';
    }
}

if (!function_exists('get_Domain')) {
    /**
     * 取当前站点域名（带协议）
     *
     * @return string 如 http://www.example.com
     */
    function get_Domain()
    {
        $https = (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443)
            || (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] == 'on');
        $host = (string)($_SERVER['HTTP_HOST'] ?? '');
        if (!preg_match('/^[a-zA-Z0-9.-]+(?::[0-9]{1,5})?$/', $host)) $host = '127.0.0.1';
        return ($https ? 'https://' : 'http://') . $host;
    }
}

if (!function_exists('get_mail_tempale')) {
    /**
     * 取邮件模板
     *
     * 支持的模板类型：
     *   1 = 验证码（$pamars 为验证码）
     *   2 = 找回密码（$pamars 为重置链接）
     *   3 = 账号失效提醒（$pamars 为平台名）
     *   4 = 会员过期通知（$pamars 为 null）
     *
     * @param int         $type   模板类型
     * @param array       $user   用户信息（含 nickname/mail）
     * @param string|null $pamars 模板变量
     * @return string HTML
     */
    function get_mail_tempale($type, $user, $pamars = null)
    {
        $webname = config('web.webname') ?: 'OneTool';
        $domain = $_SERVER['HTTP_HOST'] ?? '';
        $nickname = is_array($user) ? ($user['nickname'] ?? '用户') : '用户';
        $time = date('Y-m-d H:i:s');

        // 公共头尾
        $head = '<div id="cTMail-Wrap" style="box-sizing:border-box;text-align:center;min-width:320px;max-width:660px;border:1px solid #f6f6f6;background-color:#f7f8fa;margin:auto;padding:20px 0 30px;font-family:helvetica neue,PingFangSC-Light,arial,hiragino sans gb,microsoft yahei ui,microsoft yahei,simsun,sans-serif">'
            . '<div class="main-content"><table style="width:100%;font-weight:300;margin-bottom:10px;border-collapse:collapse"><tbody>'
            . '<tr style="font-weight:300"><td style="width:3%;max-width:30px"></td><td style="max-width:600px">'
            . '<p style="height:2px;background-color:#00a4ff;border:0;font-size:0;padding:0;width:100%;margin-top:20px"></p>'
            . '<div id="cTMail-inner" style="background-color:#fff;padding:23px 0 20px;box-shadow:0 1px 1px 0 rgba(0,0,0,.2);text-align:left">'
            . '<h1 id="cTMail-title" style="font-weight:bold;font-size:20px;line-height:36px;margin:0 0 16px">' . $webname . ' - 邮件提醒</h1>'
            . '<p style="font-size:14px;color:#333;line-height:24px;margin:0">尊敬的：' . $nickname . '，您好！</p>'
            . '<p style="font-size:14px;color:#333;line-height:24px;margin:6px 0 0;word-wrap:break-word;word-break:break-all">这封信是由 ' . $webname . '（' . $domain . '）发送的。</p>';
        $foot = '<p style="font-size:14px;line-height:26px;word-wrap:break-word;word-break:break-all;margin-top:32px">此致<br><strong>' . $webname . '</strong></p>'
            . '</div></td><td style="width:3.2%;max-width:30px"></td></tr></tbody></table></div></div>';

        switch ($type) {
            case 1: // 验证码
                $body = '<p style="font-size:14px;color:#333;line-height:24px;margin:6px 0 0">您的验证码是：<strong style="color:#00a4ff">' . $pamars . '</strong>，请不要泄露给他人。</p>';
                break;
            case 2: // 找回密码
                $body = '<p style="font-size:14px;color:#333;line-height:24px;margin:6px 0 0">您正在申请找回密码，请点击下方链接重置（链接 30 分钟内有效）：<br><a href="' . $pamars . '" target="_blank">' . $pamars . '</a></p>';
                break;
            case 3: // 账号失效
                $body = '<p style="font-size:14px;color:#333;line-height:24px;margin:6px 0 0">您在我们网站挂机的 ' . $pamars . ' 账号状态已失效，请及时更新。<br>失效时间：' . $time . '</p>';
                break;
            case 4: // 会员过期
                $body = '<p style="font-size:14px;color:#333;line-height:24px;margin:6px 0 0">您在我们网站开通的会员已经过期，部分功能可能无法正常运行。<br>过期时间：' . $time . '</p>';
                break;
            default:
                $body = '<p style="font-size:14px;color:#333;line-height:24px;margin:6px 0 0">' . $pamars . '</p>';
        }
        return $head . $body . $foot;
    }
}

if (!function_exists('check_mail')) {
    /**
     * 校验邮箱格式
     *
     * @param string $mail 邮箱
     * @return bool
     */
    function check_mail($mail)
    {
        return preg_match('/^\w+([-+.]\w+)*@\w+([-.]\w+)*\.\w+([-.]\w+)*$/', $mail) ? true : false;
    }
}

if (!function_exists('send_mail')) {
    /**
     * 发送邮件（PHPMailer + SMTP）
     *
     * @param string $to  收件人
     * @param string $sub 主题
     * @param string $msg 正文（HTML）
     * @return bool
     */
    function send_mail($to, $sub, $msg)
    {
        $mail = new PHPMailer();
        $mail->IsSMTP();
        $mail->CharSet = 'UTF-8';
        $mail->Host = config('sys.mail_smtp');
        $mail->SMTPAuth = true;
        $mail->Username = config('sys.mail_name');
        $mail->Password = config('sys.mail_pwd');
        $mail->Port = config('sys.mail_port');
        $mail->From = config('sys.mail_name');
        $mail->FromName = config('web.webname');
        $mail->AddAddress($to);
        $mail->Subject = $sub;
        $mail->Body = $msg;
        $mail->IsHTML(true);
        return $mail->Send();
    }
}

if (!function_exists('get_os')) {
    /**
     * 取客户端操作系统
     *
     * @return string
     */
    function get_os()
    {
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        if (stripos($ua, 'win') !== false) {
            if (stripos($ua, 'nt 10') !== false) return 'Windows 10';
            if (stripos($ua, 'nt 6.1') !== false) return 'Windows 7';
            return 'Windows';
        }
        if (stripos($ua, 'android') !== false) return 'Android';
        if (stripos($ua, 'iphone') !== false || stripos($ua, 'ipad') !== false) return 'iOS';
        if (stripos($ua, 'mac') !== false) return 'Mac OS';
        if (stripos($ua, 'linux') !== false) return 'Linux';
        return 'Unknown';
    }
}


if (!function_exists('getRandStr')) {
    /**
     * 生成随机字符串
     *
     * @param int $len  长度
     * @param int $type 1 = 大小写混合，0 = 小写+数字
     * @return string
     */
    function getRandStr($len = 16, $type = 0)
    {
        $chars = $type
            ? 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789'
            : 'abcdefghijklmnopqrstuvwxyz0123456789';
        $s = '';
        $max = strlen($chars) - 1;
        for ($i = 0; $i < $len; $i++) {
            // CSPRNG：卡密/密钥类场景不能用 mt_rand
            $s .= $chars[random_int(0, $max)];
        }
        return $s;
    }
}

if (!function_exists('isMobile')) {
    /**
     * 判断当前访客是否使用移动端浏览器
     *
     * @return bool
     */
    function isMobile()
    {
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        // 常见移动端 UA 关键词（含微信/QQ内置浏览器与主流机型）
        return (bool)preg_match('#(android|iphone|ipod|ipad|windows phone|blackberry|bb10|playbook|kindle|silk|mobile|micromessenger|qq/)#i', $ua);
    }
}


if (!function_exists('get_Prefix')) {
    /**
     * 生成随机数据表前缀（大小写+数字）
     *
     * @param int $len 长度
     * @return string
     */
    function get_Prefix($len = 4)
    {
        $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
        $s = '';
        $max = strlen($chars) - 1;
        for ($i = 0; $i < $len; $i++) {
            $s .= $chars[random_int(0, $max)];
        }
        return $s;
    }
}

if (!function_exists('calc_next_execute')) {
    /**
     * 计算下一次执行时间（按每日定时 HH:mm）
     *
     * 原实现用 strtotime($timing . '+1 day')，会把"今天该时刻"也推到明天，
     * 导致执行后当天定时点被跳过、实际变成"执行后 24 小时"。
     * 本函数：今天的时刻未到则返回今天，已过则返回明天。
     *
     * @param string $timing HH:mm（如 08:22）
     * @return int|null 时间戳（timing 为空或非法返回 null）
     */
    function calc_next_execute($timing)
    {
        if (empty($timing) || !preg_match('/^\d{1,2}:\d{2}$/', trim($timing))) {
            return null;
        }
        $todayTs = strtotime(date('Y-m-d') . ' ' . trim($timing));
        if ($todayTs === false) {
            return null;
        }
        // 今天该时刻未过 → 今天；已过 → 明天
        return $todayTs > time() ? $todayTs : $todayTs + 86400;
    }
}


if (!function_exists('mark_task_result')) {
    /**
     * 给任务执行结果加 [成功]/[失败] 标记
     *
     * cron（HTTP 调度）与 command（CLI 调度）两条路径共用同一判定，
     * 避免同一任务在两种调度方式下日志标记不一致。
     *
     * @param mixed $result 任务方法返回值（数组或字符串）
     * @return string 带标记的日志文本
     */
    function mark_task_result($result)
    {
        if (is_array($result)) {
            $code = $result['code'] ?? 0;
            $message = $result['message'] ?? '';
        } else {
            $code = 0;
            $message = (string)$result;
        }
        return (($code == 1 || $code == 200) ? '[成功] ' : '[失败] ') . $message;
    }
}

if (!function_exists('filterEmoji')) {
    /**
     * 过滤字符串中的 Emoji
     *
     * @param string $str 原始字符串
     * @return string
     */
    function filterEmoji($str)
    {
        return preg_replace('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', '', $str);
    }
}


if (!function_exists('putRuntimeCache')) {
    /**
     * 写运行时缓存文件
     *
     * @param string $type     缓存类型（子目录）
     * @param string $filename 文件名
     * @param string $content  内容
     * @return int|false 写入字节数
     */
    function putRuntimeCache($type, $filename, $content)
    {
        $dir = runtime_path() . $type;
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        return file_put_contents($dir . '/' . $filename, $content);
    }
}

if (!function_exists('tp_escape')) {
    /**
     * 模板默认转义：null 安全，其余行为与 htmlentities 一致。
     * 数组/对象转 JSON 字符串后再转义，避免 PHP 8.1+ null deprecation。
     */
    function tp_escape($value)
    {
        if ($value === null) {
            return '';
        }
        if (is_array($value) || is_object($value)) {
            $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        return htmlentities((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
