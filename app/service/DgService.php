<?php

namespace app\service;

use app\service\CredentialBox;
use qq\Dg;
use think\exception\ValidateException;
use think\facade\Cache;
use app\exception\BusinessException;

class DgService
{
    private $cloud; //云端操作对象

    /**
     * 检查余额是否够下单
     *
     * @param mixed $type          平台类型（netease/bilibili/...）
     * @param mixed $month         月数
     *
     * @return mixed
     */
    public function checkAfford($type, $month)
    {
        $obj = $this->getCloud();
        if (!in_array((int)$type, array(0, 1, 2), true)) {
            throw new BusinessException("下单类型错误");
        }
        if (!in_array((int)$month, array(1, 3, 6, 12, 999), true)) {
            throw new BusinessException("下单时长错误");
        }
        return $obj->checkAfford($type, $month);
    }

    /**
     * 获取自己的账号信息
     *
     * @param mixed $refresh
     *
     * @return mixed
     */
    public function getSelf($refresh = false)
    {
        if ($refresh) {
            Cache::delete('dg_' . WEB_ID . '_selfs');
        }
        $obj = $this->getCloud();
        $d =  Cache::remember('dg_' . WEB_ID . '_selfs', function () use (&$obj) {
            $data = $obj->getSelf();
            if (isset($data['code']) && $data['code'] != 200) {
                return false;
            } else {
                return $data['data'];
            }
        }, 600);
        if ($d) {
            return $d;
        } else {
            Cache::delete('dg_' . WEB_ID . '_selfs');
            return array();
        }
    }

    /**
     * 获取服务器列表
     *
     * @param mixed $refresh
     *
     * @return mixed
     */
    public function getServers($refresh = false)
    {
        if ($refresh) {
            Cache::delete('dg_' . WEB_ID . '_servers');
        }
        $obj = $this->getCloud();
        $d =  Cache::remember('dg_' . WEB_ID . '_servers', function () use (&$obj) {
            $data = $obj->getServers();
            if (isset($data['code']) && $data['code'] != 200) {
                throw new BusinessException($data['msg']);
            } else {
                $temp = array();
                foreach ($data['data']['list'] as $key) {
                    $temp[$key['key']] = $key['name'];
                }
                return $temp;
            }
        }, 600);
        if ($d) {
            return $d;
        } else {
            Cache::delete('dg_' . WEB_ID . '_servers');
            return array();
        }
    }

    /**
     * 获取区服列表
     *
     * @param mixed $refresh
     *
     * @return mixed
     */
    public function getCountries($refresh = false)
    {
        if ($refresh) {
            Cache::delete('dg_' . WEB_ID . '_phones');
        }
        $obj = $this->getCloud();
        $d =  Cache::remember('dg_' . WEB_ID . '_phones', function () use (&$obj) {
            $data = $obj->getCountries();
            if (isset($data['code']) && $data['code'] != 200) {
                return false;
            } else {
                $temp = array();
                foreach ($data['data'] as $key) {
                    $temp[$key['code']] = $key;
                }
                return $temp;
            }
        }, 600);
        if ($d) {
            return $d;
        } else {
            Cache::delete('dg_' . WEB_ID . '_phones');
            return array();
        }
    }

    /**
     * 获取项目列表
     *
     * @param mixed $refresh
     *
     * @return mixed
     */
    public function getProjects($refresh = false)
    {
        if ($refresh) {
            Cache::delete('dg_' . WEB_ID . '_projects');
        }
        $obj = $this->getCloud();
        $d =  Cache::remember('dg_' . WEB_ID . '_projects', function () use (&$obj) {
            $data = $obj->getProject();
            if (isset($data['code']) && $data['code'] != 200) {
                return false;
            } else {
                $temp = array();
                foreach ($data['data'] as $key => $value) {
                    foreach ($value as $key1 => $value1) {
                        $temp[$key1] = $value1;
                    }
                }
                return self::arraySort($temp, 'sort', 'asc');
            }
        }, 600);
        if ($d) {
            return $d;
        } else {
            Cache::delete('dg_' . WEB_ID . '_projects');
            return array();
        }
    }

    /**
     * 获取活动列表
     *
     * @param mixed $refresh
     *
     * @return mixed
     */
    public function getActivity($refresh = false)
    {
        if ($refresh) {
            Cache::delete('dg_' . WEB_ID . '_activities');
        }
        $obj = $this->getCloud();
        $d =  Cache::remember('dg_' . WEB_ID . '_activities', function () use (&$obj) {
            $data = $obj->getActivity();
            if (isset($data['code']) && $data['code'] != 200) {
                return false;
            } else {
                return $data['data'];
            }
        }, 600);
        if ($d) {
            return $d;
        } else {
            Cache::delete('dg_' . WEB_ID . '_activities');
            return array();
        }
    }

    /**
     * 修改项目设置
     *
     * @param mixed $uin           QQ 号
     * @param mixed $type          平台类型（netease/bilibili/...）
     * @param mixed $status        状态
     *
     * @return mixed
     */
    public function changeSetting($uin, $type, $status = 0)
    {
        //$status = $status == 0 ? 0 : 1;
        $project = $this->getProjects();
        if (!$project || !isset($project[$type])) {
            throw new BusinessException("该项目不存在");
        }
// 归属校验：该 uin 必须是当前用户的代购账号
        $this->checkUinOwner($uin);
        $obj = $this->getCloud();
        if ($obj->changeSetting($uin, $type, $status)) {
            $this->getUinInfo($uin, true);
            return array();
        }
        throw new BusinessException("更改项目状态失败");
    }

    /**
     * 修改订单状态
     *
     * @param mixed $uin           QQ 号
     * @param mixed $status        状态
     *
     * @return mixed
     */
    public function changeStatus($uin, $status = 0)
    {
        $this->checkUinOwner($uin);
//        $uin_info = $this->find(array('uin' => $uin));
//        if (!$uin_info) {
//            return $this->error("未查询到账号信息");
//        }
        $obj = $this->getCloud();
        if ($obj->changeStatus($uin, $status)) {
            $this->getUinInfo($uin, true);
            return array();
        }
        throw new BusinessException("更改挂机状态失败");
    }

    /**
     * 执行任务
     *
     * @param mixed $uin           QQ 号
     *
     * @return mixed
     */
    public function run($uin)
    {
        $this->checkUinOwner($uin);
//        $uin_info = $this->find(array('uin' => $uin));
//        if (!$uin_info) {
//            return $this->error("未查询到账号信息");
//        }
        $obj = $this->getCloud();
        $resp = $obj->run($uin);
        if ($resp['code'] == 200) {
            $this->getUinInfo($uin, true);
            return array();
        }
        throw new BusinessException($resp['message']);
    }

    /**
     * 获取账号详情
     *
     * @param mixed $uin           QQ 号
     * @param mixed $refresh
     *
     * @return mixed
     */
    public function getUinInfo($uin = '', $refresh = false)
    {
        $key = 'dg_infos_' . WEB_ID . '_' . $uin;
        if ($refresh) {
            Cache::delete($key);
        }
        $obj = $this->getCloud();
        $d =  Cache::remember($key, function () use (&$obj, $uin) {
            $data = $obj->getUinInfo($uin);
            if (isset($data['code']) && $data['code'] != 200) {
                return false;
            } else {
                unset($data['data']['uin']['app_id']);
                return $data['data'];
            }
        }, 600);
        if ($d) {
            return $d;
        } else {
            Cache::delete($key);
            return array();
        }
    }

    /**
     * 下单
     *
     * @param mixed $uin           QQ 号
     * @param mixed $pwd           密码
     * @param mixed $server
     * @param mixed $type          平台类型（netease/bilibili/...）
     * @param mixed $month         月数
     *
     * @return mixed
     */
    public function buy($uin, $pwd, $server, $type, $month, $fromPayCallback = false, $orderUid = 0)
    {
        // 支付回调场景：网关验签+金额核对即授权，不再依赖用户会话（异步通知无 Session）
        if (!$fromPayCallback) {
            $this->checkUinOwner($uin);
        } else {
            $this->checkUinOwnerForOrder($uin, $orderUid);
        }
        if (!in_array((int)$type, array(0, 1, 2), true)) {
            throw new BusinessException("下单类型错误");
        }
        if (!in_array((int)$month, array(1, 3, 6, 12, 999), true)) {
            throw new BusinessException("下单时长错误");
        }
        if (strlen($pwd) != 32) {
            $pwd = md5($pwd);
        }
        $obj = $this->getCloud();
        $result = $obj->buy($uin, $type, $month, $pwd, $server);
        if (is_array($result) && (int)($result['code'] ?? 0) === 200) {
            $this->getUinInfo($uin, true);
            return true;
        }
        throw new BusinessException(is_array($result) ? ($result['message'] ?? $result['msg'] ?? '云端下单失败') : '云端下单失败');
    }

    /**
     * 登录
     *
     * @param mixed $uin           QQ 号
     * @param mixed $login_type    登录方式
     * @param mixed $step          步骤
     * @param mixed $ticket        票据
     * @param mixed $rand          随机串
     * @param mixed $code          编码/返回码
     *
     * @return mixed
     */
    public function login($uin, $login_type = 'pwd', $step = 'normal', $ticket = '', $rand = '', $code = '')
    {
        $this->checkUinOwner($uin);
//        $uin_info = $this->find(array('uin' => $uin));
//        if (!$uin_info) {
//            return $this->error("未查询到账号信息");
//        }
        $obj = $this->getCloud();
        $data = $obj->login($uin, $login_type, $step, $ticket, $rand, $code);
        if (isset($data['code']) && $data['code'] == 200) {
            $this->getUinInfo($uin, true);
        }
        return $data;
    }

    /**
     * 短信验证
     *
     * @param mixed $uin           QQ 号
     * @param mixed $step          步骤
     * @param mixed $ticket        票据
     * @param mixed $rand          随机串
     * @param mixed $phone         手机号
     *
     * @return mixed
     */
    public function sms($uin, $step = '1', $ticket = '', $rand = '', $phone = '')
    {
        $this->checkUinOwner($uin);
        $obj = $this->getCloud();
        return $obj->sms($uin, $step, $ticket, $rand, $phone);
    }

    /**
     * 修改手机号
     *
     * @param mixed $uin           QQ 号
     * @param mixed $phone         手机号
     * @param mixed $phone_area    手机区号
     *
     * @return mixed
     */
    public function changePhone($uin, $phone, $phone_area = '86')
    {
        $this->checkUinOwner($uin);
        $countries = $this->getCountries();
        if (!$countries || !isset($countries[$phone_area])) {
            throw new BusinessException("手机区号不存在");
        }
//        $uin_info = $this->find(array('uin' => $uin));
//        if (!$uin_info) {
//            return $this->error("未查询到账号信息");
//        }
        $obj = $this->getCloud();
        if ($obj->changePhone($uin, $phone, $phone_area)) {
            return array();
        }
        throw new BusinessException("更改挂机手机失败");
    }

    /**
     * 修改密码
     *
     * @param mixed $uin           QQ 号
     * @param mixed $password      密码
     *
     * @return mixed
     */
    public function changePassword($uin, $password)
    {
        $this->checkUinOwner($uin);
        if (strlen($password) != 32) {
            $password = md5($password);
        }
//        $uin_info = $this->find(array('uin' => $uin));
//        if (!$uin_info) {
//            return $this->error("未查询到账号信息");
//        }
        $obj = $this->getCloud();
        if ($obj->changePassword($uin, $password)) {
            return array();
        }
        throw new BusinessException("更改挂机密码失败");
    }

    /**
     * 修改服务器
     *
     * @param mixed $uin           QQ 号
     * @param mixed $server
     *
     * @return mixed
     */
    public function changeServer($uin, $server)
    {
        $this->checkUinOwner($uin);
        $servers = $this->getServers();
        if (!$servers || !isset($servers[$server])) {
            throw new BusinessException("该地区不存在");
        }
//        $uin_info = $this->find(array('uin' => $uin));
//        if (!$uin_info) {
//            return $this->error("未查询到账号信息");
//        }
        $obj = $this->getCloud();
        if ($obj->changeServer($uin, $server)) {
            $this->getUinInfo($uin, true);
            return array();
        }
        throw new BusinessException("更改挂机地区失败");
    }

    /**
     * 修改续费时间
     *
     * @param mixed $uin           QQ 号
     * @param mixed $timing        定时（HH:mm）
     *
     * @return mixed
     */
    public function changeTiming($uin, $timing)
    {
        $this->checkUinOwner($uin);
        $timing = intval($timing);
        if ($timing < 0 || $timing >= 24 * 60) {
            throw new BusinessException("挂机时间错误");
        }
//        $uin_info = $this->find(array('uin' => $uin));
//        if (!$uin_info) {
//            return $this->error("未查询到账号信息");
//        }
        $obj = $this->getCloud();
        if ($obj->changeTiming($uin, $timing)) {
            $this->getUinInfo($uin, true);
            return array();
        }
        throw new BusinessException("更改挂机时间失败");
    }

    /**
     * 按值排序数组
     *
     * @param mixed $arr 
     * @param mixed $keys
     * @param mixed $type          平台类型（netease/bilibili/...）
     *
     * @return mixed
     */
    public static function arraySort($arr, $keys, $type = 'asc')
    {
        $keysvalue = array();
        $new_array = array();
        foreach ($arr as $k => $v) {
            $keysvalue[$k] = $v[$keys];
        }
        if ($type == 'asc') {
            asort($keysvalue);
        } else {
            arsort($keysvalue);
        }
        reset($keysvalue);
        foreach ($keysvalue as $k => $v) {
            $new_array[$k] = $arr[$k];
        }
        return $new_array;
    }


    /**
     * 校验代购账号归属
     *
     * 代购账号（dg 类型）必须绑定在当前登录用户名下，防止操作他人订单。
     *
     * @param string $uin QQ 号
     * @return void
     * @throws BusinessException
     */
    private function checkUinOwner($uin)
    {
        $account = \app\index\model\Accounts::where('type', '=', 'dg')
            ->where('user_id', '=', $uin)
            ->where('uid', '=', \think\facade\Session::get('user.uid'))
            ->find();
        if (!$account) {
            throw new BusinessException("未查询到账号信息或无权操作");
        }
    }

    /**
     * 获取云端客户端实例
     *
     * @return mixed
     */
    private function checkUinOwnerForOrder($uin, $orderUid)
    {
        if ($orderUid <= 0) throw new BusinessException('订单用户标识无效');
        $account = \app\index\model\Accounts::where('type', '=', 'dg')->where('user_id', '=', $uin)
            ->where('uid', '=', $orderUid)->where('zid', '=', WEB_ID)->find();
        if (!$account) throw new BusinessException('代购账号与订单用户不匹配');
    }

    private function getCloud()
    {
        if (config('sys.is_qqdg') != 1) {
            throw new BusinessException('功能未开启');
        }
        if (!$this->cloud) {
            $this->cloud = Dg::getInstance()->setAuthKey(config('sys.login_system_key'));
        }
        return $this->cloud;
    }
}