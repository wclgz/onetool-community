<?php

namespace qq;

/**
 * QQ 代购云端客户端
 *
 * 代购业务跑在自建云端服务上，本类只负责：
 *   1. 持有云端网关地址与授权 key
 *   2. 把各业务方法转换成统一的 HTTP 请求（action + 参数）
 *   3. 解析云端返回的 JSON
 *
 * 云端地址在后台配置：sys.dg_api（默认占位），授权 key 用 sys.login_system_key。
 */
class Dg
{

    /** @var string 云端网关地址 */
    private $gateway = '';


    /** @var string 授权 key */
    private $authKey = '';


    /** @var array 最近一次响应 */
    private $response = array();


    /** @var self 单例 */
    private static $instance = null;


    /**
     * 取单例
     *
     * @return self
     */
    public static function getInstance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }


    /**
     * 设置云端网关地址
     *
     * @param string $gateway 网关 URL
     * @return self
     */
    public function setGateway($gateway)
    {
        $this->gateway = $gateway;
        return $this;
    }


    /**
     * 设置授权 key
     *
     * @param string $authKey 授权 key
     * @return self
     */
    public function setAuthKey($authKey)
    {
        $this->authKey = $authKey;
        return $this;
    }


    /**
     * 取网关地址（优先配置）
     *
     * @return string
     */
    private function getGateway()
    {
        if (!$this->gateway) {
            $this->gateway = config('sys.dg_api') ?: '';
        }
        return $this->gateway;
    }


    /**
     * 发送请求到云端
     *
     * @param string $action 动作名
     * @param array  $data   业务参数
     * @return array 云端响应
     */
    private function request($action, $data = array())
    {
        $params = array_merge(array(
            'action' => $action,
            'key' => $this->authKey,
        ), $data);

        if ($this->getGateway() === '' || !preg_match('#^https://#i', $this->getGateway())) {
            $this->response = array('code' => 0, 'message' => '代购云端未配置或未使用 HTTPS，请在后台设置 sys.dg_api');
            return $this->response;
        }
        $raw = get_curl($this->getGateway(), http_build_query($params), 1);
        $result = json_decode($raw, true);
        $this->response = is_array($result) ? $result : array();
        return $this->response;
    }


    /**
     * 取服务器列表
     *
     * @return array
     */
    public function getServers()
    {
        return $this->request('getServers');
    }


    /**
     * 取最近一次响应
     *
     * @return array
     */
    public function getResponse()
    {
        return $this->response;
    }


    /**
     * 通用请求入口（供扩展用）
     *
     * @param string $url  地址
     * @param array  $data 参数
     * @return array
     */
    public function send($url, $data = array())
    {
        return $this->request($url, $data);
    }


    /**
     * 底层 curl 封装（保留兼容旧调用）
     *
     * @param string $url  地址
     * @param mixed  $post POST 数据
     * @return string
     */
    public function curl($url, $post = 0)
    {
        return get_curl($url, $post, 1);
    }


    /**
     * 取国家/区服列表
     *
     * @return array
     */
    public function getCountries()
    {
        return $this->request('getCountries');
    }


    /**
     * 取自己的账号信息
     *
     * @return array
     */
    public function getSelf()
    {
        return $this->request('getSelf');
    }


    /**
     * 取项目列表
     *
     * @return array
     */
    public function getProject()
    {
        return $this->request('getProject');
    }


    /**
     * 取活动列表
     *
     * @return array
     */
    public function getActivity()
    {
        return $this->request('getActivity');
    }


    /**
     * 检查额度是否够下单
     *
     * @param string $type  类型
     * @param int    $month 月数
     * @return array
     */
    public function checkAfford($type, $month)
    {
        return $this->request('checkAfford', array('type' => $type, 'month' => $month));
    }


    /**
     * 下单购买
     *
     * @param string $uin        QQ 号
     * @param string $type       类型
     * @param int    $month      月数
     * @param string $pwd        密码
     * @param string $server_key 服务器 key
     * @return array
     */
    public function buy($uin, $type, $month, $pwd = "", $server_key = "")
    {
        return $this->request('buy', array(
            'uin' => $uin,
            'type' => $type,
            'month' => $month,
            'pwd' => $pwd,
            'server_key' => $server_key,
        ));
    }


    /**
     * 修改代购设置
     *
     * @param string $uin    QQ 号
     * @param string $type   类型
     * @param string $status 状态
     * @return array
     */
    public function changeSetting($uin, $type, $status)
    {
        return $this->request('changeSetting', array(
            'uin' => $uin, 'type' => $type, 'status' => $status,
        ));
    }


    /**
     * 修改服务器
     *
     * @param string $uin        QQ 号
     * @param string $server_key 服务器 key
     * @return array
     */
    public function changeServer($uin, $server_key)
    {
        return $this->request('changeServer', array(
            'uin' => $uin, 'server_key' => $server_key,
        ));
    }


    /**
     * 修改续费时间
     *
     * @param string $uin    QQ 号
     * @param string $timing 时间
     * @return array
     */
    public function changeTiming($uin, $timing)
    {
        return $this->request('changeTiming', array(
            'uin' => $uin, 'timing' => $timing,
        ));
    }


    /**
     * 修改密码
     *
     * @param string $uin QQ 号
     * @param string $pwd 新密码
     * @return array
     */
    public function changePassword($uin, $pwd)
    {
        return $this->request('changePassword', array(
            'uin' => $uin, 'pwd' => $pwd,
        ));
    }


    /**
     * 修改手机号
     *
     * @param string $uin        QQ 号
     * @param string $phone      手机号
     * @param string $phone_area 区号
     * @return array
     */
    public function changePhone($uin, $phone, $phone_area)
    {
        return $this->request('changePhone', array(
            'uin' => $uin, 'phone' => $phone, 'phone_area' => $phone_area,
        ));
    }


    /**
     * 修改订单状态
     *
     * @param string $uin    QQ 号
     * @param int    $status 状态
     * @return array
     */
    public function changeStatus($uin, $status = 0)
    {
        return $this->request('changeStatus', array(
            'uin' => $uin, 'status' => $status,
        ));
    }


    /**
     * 取账号详情
     *
     * @param string $uin QQ 号
     * @return array
     */
    public function getUinInfo($uin)
    {
        return $this->request('getUinInfo', array('uin' => $uin));
    }


    /**
     * 执行一次任务
     *
     * @param string $uin QQ 号
     * @return array
     */
    public function run($uin)
    {
        return $this->request('run', array('uin' => $uin));
    }


    /**
     * 删除订单
     *
     * @param string $uin QQ 号
     * @return array
     */
    public function delete($uin)
    {
        return $this->request('delete', array('uin' => $uin));
    }


    /**
     * 登录代购账号
     *
     * @param string $uin        QQ 号
     * @param string $login_type 登录方式（pwd/qr/sms）
     * @param string $step       步骤
     * @param string $ticket     票据
     * @param string $rand       随机串
     * @param string $code       验证码
     * @return array
     */
    public function login($uin, $login_type = 'pwd', $step = 'normal', $ticket = '', $rand = '', $code = '')
    {
        return $this->request('login', array(
            'uin' => $uin,
            'login_type' => $login_type,
            'step' => $step,
            'ticket' => $ticket,
            'rand' => $rand,
            'code' => $code,
        ));
    }


    /**
     * 短信验证
     *
     * @param string $uin   QQ 号
     * @param string $step  步骤
     * @param string $ticket 票据
     * @param string $rand  随机串
     * @param string $phone 手机号
     * @return array
     */
    public function sms($uin, $step = 'normal', $ticket = '', $rand = '', $phone = '')
    {
        return $this->request('sms', array(
            'uin' => $uin,
            'step' => $step,
            'ticket' => $ticket,
            'rand' => $rand,
            'phone' => $phone,
        ));
    }


}
