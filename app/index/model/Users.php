<?php
declare (strict_types=1);

namespace app\index\model;

use app\index\validate\Users as UsersValidate;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\exception\ValidateException;
use think\facade\Cache;
use think\facade\Config;
use think\facade\Session;
use think\facade\View;
use think\Model;
use think\response\Json;


class Users extends Model
{
    protected $pk = 'uid';


    /**
     * reg 用户注册
     * @param $data
     * @return Json|void
     * @author BadCen
     */
    public static function reg($data)
    {
        if (config('sys.reg_close') == 1) {
            return resultJson(-1, '已关闭注册');
        }
        //自动验证
        try {
            validate(UsersValidate::class)->scene('reg')->check($data);
        } catch (ValidateException $e) {
            //验证失败 输出错误信息
            return resultJson(-1, $e->getMessage());
        }
        $self = new static();
        if (config('sys.reg_iplimit') == 1) {
            if ($self->where('login_ip', real_ip())->find()) {
                return resultJson(-1, 'IP已经注册过账号');
            }
        }
        if ($self->where('username', $data['username'])->find()) {
            return resultJson(-1, '用户名已存在');
        } elseif ($self->where('qq', $data['qq'])->find()) {
            return resultJson(-1, '该QQ已存在');
        } else {
            if (config('sys.reg_free_vip') == 1) {
                $vip_start = date('Y-m-d H:i:s');
                $vip_end = date('Y-m-d', strtotime('+' . config('sys.reg_free_vip_day') . 'day'));
            }
            if (config('sys.reg_free_quota') == 1) {
                $quota = config('sys.reg_free_quota_num');
            }
            if (config('sys.reg_free_money') == 1) {
                $money = config('sys.reg_free_money_num');
            }
            if (config('sys.reg_free_agent') == 1) {
                $give = config('sys.reg_free_agent_grand');
                switch ($give) {
                    case 1:
                        $agent = 1;
                        break;
                    case 2:
                        $agent = 2;
                        break;
                    case 3:
                        $agent = 3;
                        break;
                }
            } else {
                $agent = 0;
            }
            $ret = $self->create([
                'web_id' => WEB_ID,
                'username' => $data['username'],
                'password' => password_hash($data['password'], PASSWORD_BCRYPT),
                'qq' => $data['qq'],
                'mail' => $data['qq'] . '@qq.com',
                'nickname' => get_qqname($data['qq']),
                'money' => $money ?? 0.00,
                'quota' => $quota ?? 0,
                'vip_start' => $vip_start ?? null,
                'vip_end' => $vip_end ?? null,
                'agent' => $agent ?? 0,
                'login_time' => time(),
                'login_ip' => real_ip(),
                'login_city' => get_ip_city(real_ip()),
            ]);
            if ($ret->uid) {
                return resultJson(1, '注册成功');
            } else {
                return resultJson(0, '注册失败');
            }
        }
    }


    /**
     * qqlogin QQ登录
     * @param $userInfo
     * @return bool|string
     * @author BadCen
     */
    public static function qqlogin($userInfo)
    {
        $self = new static();
        $row = is_array($userInfo) ? Users::where('uid', '=', $userInfo['uid'])->where('web_id', '=', WEB_ID)->find() : false;
        if (!$row || (int)$row['state'] !== 1) {
            View::assign([
                'msg' => '该账号已被封禁',
                'url' => url('index/index')
            ]);
            return View::fetch('/common/alert');
        } else {
            Session::set('user', $row->toArray());
            $update = $self->where('uid', '=', $row['uid'])
                ->update([
                    'login_ip' => real_ip(),
                    'login_city' => get_ip_city(real_ip()),
                    'login_time' => time()
                ]);
            if ($update) {
                return true;
            } else {
                return false;
            }
        }
    }


    /**
     * findPass 找回密码
     * @param $data
     * @return Json|void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     * @author BadCen
     */
    public static function findPass($data)
    {
        //自动验证
        try {
            validate(UsersValidate::class)->scene('find')->check($data);
        } catch (ValidateException $e) {
            //验证失败 输出错误信息
            return resultJson(-1, $e->getMessage());
        }
        $self = new static();
        $row = $self->where('mail', '=', $data['mail'])->where('web_id', '=', WEB_ID)->find();
        if (!$row) {
            return resultJson(-1, '邮箱不存在');
        } else {
            $user_data = $self->where('mail', '=', $data['mail'])->find();
            $token = md5($user_data['uid'] . $user_data['username'] . $user_data['password'] . time() . real_ip());
            Users::updateByUid($user_data['uid'], [
                'sid' => $token
            ]);
            $sign = get_Domain() . 'index/login/reset/?mail=' . $data['mail'] . '&token=' . $token . '&access=' . get_os();
            $content = get_mail_tempale(2, $user_data, $sign);
            $result = Captcha::send_captcha($data['mail'], '找回密码', $content);
            // 只有真实发送成功才写入重置令牌
            if (is_array($result) && ($result['code'] ?? 0) == 1) {
                Captcha::add([
                    'type' => '2',
                    'code' => $token,
                    'send' => $data['mail']
                ]);
            }
            return resultJson($result['code'] ?? 0, $result['message'] ?? '发送失败');
        }
    }


    /**
     * updateByUid 更新用户信息
     * @param $uid
     * @param $data
     * @author BadCen
     */
    public static function updateByUid($uid, $data = [])
    {
        $self = new static();
        // 必须带 web_id：防止跨站更新其它站点的用户
        if (($result = $self->where('uid', '=', $uid)->where('web_id', '=', WEB_ID)->update($data)) !== false) {
            return $result;
        }
        return false;
    }


    /**
     * reset 重置密码
     * @param $data
     * @return Json|void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     * @author BadCen
     */
    public static function reset($data)
    {
        //自动验证
        try {
            validate(UsersValidate::class)->scene('reset')->check($data);
        } catch (ValidateException $e) {
            //验证失败 输出错误信息
            return resultJson(-1, $e->getMessage());
        }
        $self = new static();
        $captchaModel = new Captcha();
        $row = $self->where('mail', '=', $data['mail'])->where('web_id', '=', WEB_ID)->find();
        $captcha = $captchaModel->where('type', '=', '2')->where('send', '=', $data['mail'])->where('status', '=', 0)->order('id', 'desc')->find();
        if (!$captcha) {
            return resultJson(-1, 'Token不存在或已使用');
        }
        // 令牌 30 分钟内有效（captcha.time 为入库时间戳）
        if (!empty($captcha['time']) && (time() - (int)$captcha['time']) > 1800) {
            return resultJson(-1, 'Token已过期，请重新申请');
        }
        $token = $captcha['code'];
        if (!$row) {
            return resultJson(-1, '邮箱不存在');
        } elseif ($data['token'] != $token || !isset($token) || !isset($data['token'])) {
            return resultJson(-1, 'Token错误');
        } else {
            $new_pass = password_hash($data['repass'], PASSWORD_BCRYPT);
            if (Users::where('uid', '=', $row['uid'])->where('web_id', '=', WEB_ID)->update([
                'password' => $new_pass,
                'sid' => bin2hex(random_bytes(32))
            ])) {
                Captcha::where('id', '=', $captcha['id'])->update(['status' => 1]);
                $login = [
                    'username' => $row['username'],
                    'password' => $data['password']
                ];
                Users::login($login);
                return resultJson(1, '重置密码成功，登录中');
            } else {
                return resultJson(0, '重置密码失败，请重新操作！');
            }
        }
    }


    /**
     * login 用户登录
     * @param $data
     * @return Json
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     * @author BadCen
     */
    public static function login($data)
    {
        //自动验证
        try {
            validate(UsersValidate::class)->scene('login')->check($data);
        } catch (ValidateException $e) {
            //验证失败 输出错误信息
            return resultJson(-1, $e->getError());
        }
        $self = new static();
        $rateKey = 'login_' . WEB_ID . '_' . sha1(strtolower((string)$data['username']) . '|' . real_ip());
        if (!self::allowLoginAttempt($rateKey)) return resultJson(-1, '登录尝试过于频繁，请 15 分钟后再试');
        $row = $self->where('username', '=', $data['username'])->where('web_id', '=', WEB_ID)->find();
        if (!$row) {
            self::recordLoginFailure($rateKey);
            return resultJson(-1, '用户名或密码错误');
        } elseif ($row['state'] !== 1) {
            return resultJson(-1, '该账号已被封禁');
        } elseif ($row['password'] !== md5($data['password']) && !password_verify($data['password'], $row['password'])) {
            self::recordLoginFailure($rateKey);
            return resultJson(-1, '用户名或密码错误');
        } elseif ((int)$row['web_id'] !== (int)WEB_ID) {
            $site = Weblist::where('web_id', '=', $row['web_id'])->find();
            return resultJson(-1001, '该账号不属于当前站点，正在跳转到' . $site['domain'] . '进行登录', ['url' => $site['domain']]);
        } else {
            self::clearLoginAttempts($rateKey);
            $sign = bin2hex(random_bytes(32));
            $self->where('uid', '=', $row['uid'])
                ->where('web_id', '=', WEB_ID)
                ->update([
                    'password' => password_hash($data['password'], PASSWORD_BCRYPT),
                    'sid' => $sign,
                    'login_ip' => real_ip(),
                    'login_city' => get_ip_city(real_ip()),
                    'login_time' => time()
                ]);
            $session_data = $self->where('uid', $row['uid'])->withoutField('password')->find();
            Session::regenerate();
            Session::set('user', $session_data->toArray());
            return resultJson(1, '登录成功');
        }
    }


    /**
     * changePassWord 修改密码
     * @param $uid
     * @param $data
     * @return Json
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     * @author BadCen
     */
    public static function changePassWord($uid, $data)
    {
        //自动验证
        try {
            validate(UsersValidate::class)->scene('changePassWord')->check($data);
        } catch (ValidateException $e) {
            //验证失败 输出错误信息
            return resultJson(-1, $e->getError());
        }
        $self = new static();
        $row = $self->where('uid', '=', $uid)->where('web_id', '=', WEB_ID)->find();
        if (!$row || $uid != Session::get('user.uid')) {
            return resultJson(-1, '非法操作');
        }
        if ($row['password'] !== md5($data['outpass']) && !password_verify($data['outpass'], $row['password'])) {
            return resultJson(-1, '原密码错误');
        } else {
            $newPass = password_hash($data['repass'], PASSWORD_BCRYPT);
            if (Users::where('uid', '=', Session::get('user.uid'))->where('web_id', '=', WEB_ID)->update(['password' => $newPass, 'sid' => bin2hex(random_bytes(32))])) {
                Session::delete('user');
                return resultJson(1, '修改成功，请重新登录');
            } else {
                return resultJson(0, '修改失败');
            }
        }
    }


    private static function allowLoginAttempt($key)
    {
        $file = runtime_path() . 'login_limits/' . sha1($key) . '.json';
        $data = is_file($file) ? json_decode((string)file_get_contents($file), true) : [];
        return (int)($data['count'] ?? 0) < 8 || (int)($data['until'] ?? 0) < time();
    }

    private static function recordLoginFailure($key)
    {
        $dir = runtime_path() . 'login_limits';
        if (!is_dir($dir)) mkdir($dir, 0700, true);
        $file = $dir . '/' . sha1($key) . '.json';
        $handle = fopen($file, 'c+');
        if (!$handle) return;
        try {
            flock($handle, LOCK_EX);
            $data = json_decode(stream_get_contents($handle), true) ?: [];
            $data = ['count' => (int)($data['count'] ?? 0) + 1, 'until' => time() + 900];
            ftruncate($handle, 0); rewind($handle); fwrite($handle, json_encode($data));
        } finally { fclose($handle); }
    }

    private static function clearLoginAttempts($key)
    {
        @unlink(runtime_path() . 'login_limits/' . sha1($key) . '.json');
    }

    /**
     * updateMyInfo 更新用户的SESSION缓存
     * @author BadCen
     */
    public static function getByUid($uid)
    {
        $self = new static();
        if ($result = $self->where('uid', '=', $uid)->find()) {
            return $result;
        }
        return false;
    }

    /**
     * 刷新当前用户 Session
     *
     * @return mixed
     */
    public static function updateMyInfo()
    {
        $self = new static();
        $ret = $self->getByUid(Session::get('user.uid'));
        if ($ret) {
            session::set('user', $ret->toArray());
        }
    }


    /**
     * logout 注销登录
     * @return Json
     * @author BadCen
     */
    public static function logout()
    {
        Session::delete("user");
        return resultJson(1, '退出登录成功');
    }


    /**
     * userCount 用户数量
     * @return false|int
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     * @author BadCen
     */
    public static function userCount()
    {
        $self = new static();
        return $self->where('web_id', '=', WEB_ID)->count('uid');
    }

    /**
     * agentCount 代理数量
     * @return false|int
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     * @author BadCen
     */
    public
    static function agentCount()
    {
        $self = new static();
        return $self->where('agent', '<>', 0)->where('web_id', '=', WEB_ID)->select()->count('uid');
    }


    /**
     * findByUid
     * @param $uid
     * @return Users|array|false|Model|null
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     * @author BadCen
     */
    public static function findByUid($uid)
    {
        $self = new static();
        if ($result = $self->where('uid', $uid)->find()) {
            return $result;
        }
        return false;
    }

    /**
     * 后台分页查询用户
     *
     * @return mixed
     */
    public static function getUserList()
    {
        $start = (int)input('post.start');
        $length = (int)input('post.length');
        $search = input('post.search') ?: array();

        $self = new static();
        $query = $self->alias('a');
        $query->withoutField('password,sid,token');

        $nickname = $search['nickname'] ?? '';

        if (!empty($search['uid'])) $query->where('uid', '=',  $search['uid']);
        if (!empty($search['nickname'])) $query->where('nickname', 'like',  "%$nickname%");
        if (!empty($search['username'])) $query->where('username', '=',  $search['username']);
        if (!empty($search['qq'])) $query->where('qq', '=',  $search['qq']);
        if (isset($search['status']) && is_numeric($search['status'])) $query->where('state', '=', $search['status']);

        if (WEB_ID != 1) {
            $query->where('web_id', '=', WEB_ID);
        }

        if ($result = $query->order('a.uid desc')->limit($start, $length)->select()) {
            return [
                'total' => $query->count('uid'),
                'page' => input('post.page'),
                'data' => $result,
            ];
        }
        return false;
    }

    /**
     * 按 uid 删除
     *
     * @param mixed $uid           用户 UID
     *
     * @return mixed
     */
    public static function delByUid($uid)
    {
        $self = new static();
        // 必须带 web_id：防止分站管理员删除其它站点的用户
        if ($result = $self->where('uid', '=', $uid)->where('web_id', '=', WEB_ID)->delete()) {
            return $result;
        } else {
            return false;
        }
    }

    /**
     * 按站点 ID 删除
     *
     * @param mixed $id            记录 ID
     *
     * @return mixed
     */
    public static function delBySiteid($id)
    {
        $self = new static();
        if ($self->where('web_id', '=', $id)->delete()) {
            return true;
        }
        return false;
    }

}