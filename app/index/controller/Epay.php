<?php

namespace app\index\controller;

use app\index\model\Order;
use app\index\model\Pays;
use app\index\model\Users;
use app\index\model\Weblist;
use app\service\DgService;
use epay\EpayNotify;
use epay\EpaySubmit;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\facade\Db;
use think\facade\Request;
use think\facade\Session;
use think\facade\View;

/**
 * 易支付（Epay）支付控制器
 *
 * 处理易支付网关的下单与回调，支持 6 种业务：
 *   vip   开通/续费 VIP
 *   quota 购买配额
 *   agent 购买代理等级
 *   money 余额充值
 *   site  购买站群站点
 *   dg    代购服务
 *
 * 回调分两类：
 *   *_Return  同步跳回（浏览器），只做提示
 *   *_Notify  异步通知（网关服务器），验签后发商品
 *
 * 密钥与商户号从 cloud_configs 表读取：
 *   sys.epay_id / sys.epay_key / sys.epay_url
 */
class Epay
{

    /** 登录校验中间件 */
    protected $middleware = ["app\middleware\CheckLoginUser"];

    /**
     * 中间件只为用户主动发起支付的入口保留，不能拦截支付服务器异步通知。
     * 回调的认证依赖网关签名，不依赖用户 Session。
     */
    public function __construct()
    {
        $action = request()->action();
        if (substr($action, -7) === '_Notify' || substr($action, -7) === '_Return') {
            $this->middleware = [];
        }
        $this->initConfig();
    }


    /** @var array 易支付商户配置 */
    private $epay_config;


    /**
     * 初始化：从站点配置组装易支付商户参数
     */
    private function initConfig()
    {
        $this->epay_config = array(
            'partner' => config('sys.epay_id'),
            'key' => config('sys.epay_key'),
            'sign_type' => strtoupper('MD5'),
            'input_charset' => strtolower('utf-8'),
            'transport' => 'http',
            'apiurl' => config('sys.epay_url'),
        );
    }


    /**
     * 空操作：支付回调的兜底入口
     *
     * @return \think\response\View
     */
    public function _empty()
    {
        return $this->alert('非法请求');
    }


    /**
     * 支付入口：校验参数 → 查订单 → 生成收银台表单
     *
     * 支付平台把用户带回 /index/epay/submit?orderid=xx&type=alipay
     *
     * @return \think\response\View
     */
    public function submit()
    {
        $params = input('get.');

        // 1. 缺少支付方式
        if (!isset($params['type'])) {
            return $this->alert('支付方式错误');
        }

        // 2. 订单不存在
        $order = Pays::where('orderid', '=', $params['orderid'] ?? '')->where('uid', '=', session('user.uid'))->where('status', '=', 0)->where('zid', '=', WEB_ID)->find();
        if (!$order) {
            // 区分"已支付/非本人"与"真不存在"，给用户准确提示
            $exists = Pays::where('orderid', '=', $params['orderid'] ?? '')->where('uid', '=', session('user.uid'))->where('zid', '=', WEB_ID)->find();
            if ($exists && (int)$exists['status'] !== 0) {
                return $this->alert('该订单已支付，无需重复付款');
            }
            return $this->alert('该订单号不存在，请重新发起支付请求');
        }

        // 3. 订单存在 → 生成收银台表单（Pay 内部直接输出，用 exit 终止）
        exit($this->Pay(
            $order['orderid'],
            $order['name'],
            $order['money'],
            $params['type'],
            $order['shop'],
            $order['shopid']
        ));
    }


    /**
     * 组装订单并跳转易支付收银台
     *
     * @param string $orderid 订单号
     * @param string $name    商品名
     * @param string $price   金额（元）
     * @param string $type    业务类型
     * @param string $shop    商品标识
     * @param int    $shopid  商品规格 ID
     * @return string 自动提交的支付表单 HTML
     */
    public function Pay($orderid, $name, $price, $type, $shop, $shopid)
    {
        // 回调地址：当前域名 + /index/epay/{shop}_Notify 与 _Return
        $scheme = request()->scheme() . '://' . $_SERVER['HTTP_HOST'];
        $notifyUrl = $scheme . url('Epay/' . $shop . '_Notify');
        $returnUrl = $scheme . url('Epay/' . $shop . '_Return');

        // 收银台所需订单参数
        $order = array(
            'pid' => trim($this->epay_config['partner']),
            'type' => $type,
            'notify_url' => $notifyUrl,
            'return_url' => $returnUrl,
            'out_trade_no' => $orderid,
            'name' => $name,
            'money' => $price,
            'sitename' => config('web.webname'),
        );

        // 调易支付 SDK 生成自动提交表单
        $submit = new EpaySubmit($this->epay_config);
        return $submit->buildRequestForm($order, 'get');
    }


    /**
     * VIP 同步跳回
     *
     * @return \think\response\View
     */
    public function vip_Return()
    {
        return $this->handleReturn();
    }


    /**
     * VIP 异步通知：验签 → 记账 → 发 VIP
     *
     * @return string success / fail
     */
    public function vip_Notify()
    {
        $expectedShop = 'vip';
        $params = Request::get();
        $notify = new EpayNotify($this->epay_config);

        // 1. 验签
        if (!$notify->verifyNotify()) {
            return 'fail';
        }

        // 2. 取订单与用户
        $order = Pays::findByOrderId($params['out_trade_no']);
        if (!$order || !$this->validatePaymentCallback($params, $order, $expectedShop)) {
            return 'fail';
        }
        $user = Users::where('uid', '=', $order['uid'])->where('web_id', '=', WEB_ID)->find();
        if (!$user) return 'fail';

        // 3. 已处理过的订单直接返回成功（幂等）
        if ((int)$order['status'] !== 0) {
            return 'success';
        }

        // 4. 落一条流水
        if (!$this->claimPayment($params, $order)) return 'success';

        // 5. 标记订单已支付
        // 订单已在领取发货权时标记为已支付

        // 6. 发 VIP：在原有到期时间上顺延（新用户 vip_end 为空时从当前时间起算）
        $days = is_Vip_Day($order['shopid']);
        try {
            $base = strtotime((string)$user['vip_end']);
            if ($base === false || $base <= time()) $base = time();
            $vipEnd = date('Y-m-d H:i:s', strtotime("+{$days} day", $base));
            $updated = Users::where('uid', '=', $order['uid'])->where('web_id', '=', WEB_ID)->update(array(
                'vip_start' => date('Y-m-d H:i:s'), 'vip_end' => $vipEnd,
            ));
        } catch (\Throwable $e) {
            $updated = false;
        }
        if ($updated === false) { $this->releasePayment($order); return 'fail'; }
        return 'success';
    }


    /**
     * 配额同步跳回
     *
     * @return \think\response\View
     */
    public function quota_Return()
    {
        return $this->handleReturn();
    }


    /**
     * 配额异步通知：验签 → 加配额
     *
     * @return string
     */
    public function quota_Notify()
    {
        $expectedShop = 'quota';
        $params = Request::get();
        $notify = new EpayNotify($this->epay_config);

        if (!$notify->verifyNotify()) {
            return 'fail';
        }

        $order = Pays::findByOrderId($params['out_trade_no']);
        if (!$order || !$this->validatePaymentCallback($params, $order, $expectedShop)) {
            return 'fail';
        }
        // 已支付订单先做幂等应答。分站开通后用户 web_id 会变化，
        // 不能因主站重复通知找不到原站用户而把成功订单改成失败。
        if ((int)$order['status'] !== 0) {
            return 'success';
        }
        $user = Users::where('uid', '=', $order['uid'])->where('web_id', '=', WEB_ID)->find();
        if (!$user) return 'fail';

        if (!$this->claimPayment($params, $order)) return 'success';

        // 订单已在领取发货权时标记为已支付

        // 配额 = 当前配额 + 商品配额数
        $quota = is_Quota_Num($order['shopid']);
        $updated = Users::where('uid', '=', $order['uid'])->where('web_id', '=', WEB_ID)->inc('quota', $quota)->update();
        if ($updated === false) { $this->releasePayment($order); return 'fail'; }
        return 'success';
    }


    /**
     * 代理同步跳回
     *
     * @return \think\response\View
     */
    public function agent_Return()
    {
        return $this->handleReturn();
    }


    /**
     * 代理异步通知：验签 → 升级代理等级
     *
     * @return string
     */
    public function agent_Notify()
    {
        $expectedShop = 'agent';
        $params = Request::get();
        $notify = new EpayNotify($this->epay_config);

        if (!$notify->verifyNotify()) {
            return 'fail';
        }

        $order = Pays::findByOrderId($params['out_trade_no']);
        if (!$order || !$this->validatePaymentCallback($params, $order, $expectedShop)) {
            return 'fail';
        }
        // 已支付订单先做幂等应答。分站开通后用户 web_id 会变化，
        // 不能因主站重复通知找不到原站用户而把成功订单改成失败。
        if ((int)$order['status'] !== 0) {
            return 'success';
        }
        $user = Users::where('uid', '=', $order['uid'])->where('web_id', '=', WEB_ID)->find();
        if (!$user) return 'fail';

        if (!$this->claimPayment($params, $order)) return 'success';

        // 订单已在领取发货权时标记为已支付

        // 代理等级由 shopid 决定
        $updated = Users::where('uid', '=', $order['uid'])->where('web_id', '=', WEB_ID)->update(array('agent' => $order['shopid']));
        if ($updated === false) { $this->releasePayment($order); return 'fail'; }
        return 'success';
    }


    /**
     * 余额同步跳回
     *
     * @return \think\response\View
     */
    public function money_Return()
    {
        return $this->handleReturn();
    }


    /**
     * 余额异步通知：验签 → 加余额
     *
     * @return string
     */
    public function money_Notify()
    {
        $expectedShop = 'money';
        $params = Request::get();
        $notify = new EpayNotify($this->epay_config);

        if (!$notify->verifyNotify()) {
            return 'fail';
        }

        $order = Pays::findByOrderId($params['out_trade_no']);
        if (!$order || !$this->validatePaymentCallback($params, $order, $expectedShop)) {
            return 'fail';
        }
        // 已支付订单先做幂等应答。分站开通后用户 web_id 会变化，
        // 不能因主站重复通知找不到原站用户而把成功订单改成失败。
        if ((int)$order['status'] !== 0) {
            return 'success';
        }
        $user = Users::where('uid', '=', $order['uid'])->where('web_id', '=', WEB_ID)->find();
        if (!$user) return 'fail';

        if (!$this->claimPayment($params, $order)) return 'success';

        // 订单已在领取发货权时标记为已支付

        // 余额 = 当前余额 + 订单金额
        $updated = Users::where('uid', '=', $order['uid'])->where('web_id', '=', WEB_ID)->inc('money', $order['money'])->update();
        if ($updated === false) { $this->releasePayment($order); return 'fail'; }
        return 'success';
    }


    /**
     * 站群同步跳回
     *
     * @return \think\response\View
     */
    public function site_Return()
    {
        return $this->handleReturn();
    }


    /**
     * 站群异步通知：验签 → 开通站点
     *
     * @return string
     */
    public function site_Notify()
    {
        $expectedShop = 'site';
        $params = Request::get();
        $notify = new EpayNotify($this->epay_config);

        if (!$notify->verifyNotify()) {
            return 'fail';
        }

        $order = Pays::findByOrderId($params['out_trade_no']);
        if (!$order || !$this->validatePaymentCallback($params, $order, $expectedShop)) {
            return 'fail';
        }
        // 已支付订单先做幂等应答。分站开通后用户 web_id 会变化，
        // 不能因主站重复通知找不到原站用户而把成功订单改成失败。
        if ((int)$order['status'] !== 0) {
            return 'success';
        }
        $user = Users::where('uid', '=', $order['uid'])->where('web_id', '=', WEB_ID)->find();
        if (!$user) return 'fail';

        if (!$this->claimPayment($params, $order)) return 'success';

        // 订单已在领取发货权时标记为已支付

        // 分站商品规格映射（1/2/3/4 对应 30/90/180/365 天）
        $siteDays = array(1 => 30, 2 => 90, 3 => 180, 4 => 365);
        if (!isset($siteDays[(int)$order['shopid']])) { $this->releasePayment($order); return 'fail'; }
        $days = $siteDays[(int)$order['shopid']];
        // 站点信息从订单数据读取（异步通知无用户会话，不能读 Session）
        $siteInfo = json_decode($order['data'] ?? '[]', true);
        if (!is_array($siteInfo) || empty($siteInfo['prefix']) || empty($siteInfo['domain'])) { $this->releasePayment($order); return 'fail'; }
        $domain = $siteInfo['prefix'] . '.' . $siteInfo['domain'];
        // 同一订单重复通知且分站已完整开通时直接成功，供支付平台停止重试。
        $existing = Weblist::where('domain', '=', $domain)->where('user_id', '=', $order['uid'])->find();
        if ($existing) {
            if (is_file(root_path() . 'public/static/site.sql') && \think\facade\Db::table($existing['prefix'] . 'configs')->where('k', '=', 'cronkey')->find()) return 'success';
            $this->releasePayment($order);
            return 'fail';
        }
        $prefix = get_Prefix() . '_';
        if ($domain === $_SERVER['HTTP_HOST'] || Weblist::where('domain', '=', $domain)->find()) { $this->releasePayment($order); return 'fail'; }

        $webId = Weblist::field('sup_id,user_id,webname,domain,user_qq,mail,start_time,end_time,prefix,web_key')
            ->insertGetId(array(
                'sup_id' => WEB_ID,
                'user_id' => $order['uid'],
                'webname' => ($siteInfo['webname'] ?? '') ?: $order['name'],
                'domain' => $domain,
                'user_qq' => $user['qq'] ?? '',
                'mail' => $user['mail'] ?? '',
                'start_time' => date('Y-m-d H:i:s'),
                'end_time' => date('Y-m-d H:i:s', strtotime("+{$days} day")),
                'prefix' => $prefix,
                'web_key' => getRandStr(32),
            ));

        if (!$webId) { $this->releasePayment($order); return 'fail'; }
        try {
            \app\admin\model\Weblist::initializeSiteSchema($prefix);
            Users::where('uid', '=', $order['uid'])->where('web_id', '=', WEB_ID)->update(['power' => 6, 'web_id' => $webId]);
        } catch (\Throwable $e) {
            Weblist::where('web_id', '=', $webId)->delete();
            $this->releasePayment($order);
            return 'fail';
        }
        return 'success';
    }


    /**
     * 代购同步跳回
     *
     * @return \think\response\View
     */
    public function dg_Return(DgService $dgService)
    {
        return $this->handleReturn();
    }


    /**
     * 代购异步通知：验签 → 调代购服务
     *
     * @param DgService $dgService 代购服务（自动注入）
     * @return string
     */
    public function dg_Notify(DgService $dgService)
    {
        $expectedShop = 'dg';
        $params = Request::get();
        $notify = new EpayNotify($this->epay_config);

        if (!$notify->verifyNotify()) {
            return 'fail';
        }

        $order = Pays::findByOrderId($params['out_trade_no']);
        if (!$order || !$this->validatePaymentCallback($params, $order, $expectedShop)) {
            return 'fail';
        }
        // 已支付订单先做幂等应答。分站开通后用户 web_id 会变化，
        // 不能因主站重复通知找不到原站用户而把成功订单改成失败。
        if ((int)$order['status'] !== 0) {
            return 'success';
        }
        $user = Users::where('uid', '=', $order['uid'])->where('web_id', '=', WEB_ID)->find();
        if (!$user) return 'fail';

        if (!$this->claimPayment($params, $order)) return 'success';

        // 订单已在领取发货权时标记为已支付

        // 代购下单：订单凭据解密、归属校验、结构化结果判断。
        try {
            $dgInfo = \app\service\CredentialBox::decryptJson($order['data'] ?? '[]');
            $dgService->buy(
                $dgInfo['uin'] ?? '', $dgInfo['pwd'] ?? '', $dgInfo['server_key'] ?? ($dgInfo['server'] ?? ''),
                $dgInfo['type'] ?? '', $dgInfo['month'] ?? 1, true, (int)$order['uid']
            );
        } catch (\Throwable $e) {
            $this->releasePayment($order);
            return 'fail';
        }

        return 'success';
    }


    /**
     * 核对易支付回调的订单、商户号、金额和成功状态。
     *
     * @param array $params 回调参数
     * @param array $order  本地订单
     * @return bool
     */
    private function claimPayment($params, $order)
    {
        if ((int)$order['status'] !== 0) return false;
        $claimed = Pays::where('orderid', '=', $order['orderid'])->where('zid', '=', WEB_ID)->where('status', '=', 0)->update([
            'status' => 1, 'endtime' => date('Y-m-d H:i:s'),
        ]);
        if (!$claimed) return false;
        $this->addOrderRecord($params, $order);
        return true;
    }

    private function releasePayment($order)
    {
        Pays::where('orderid', '=', $order['orderid'])->where('zid', '=', WEB_ID)->where('status', '=', 1)->update(['status' => 0, 'endtime' => null]);
    }

    private function validatePaymentCallback($params, $order, $expectedShop)
    {
        $status = $params['trade_status'] ?? '';
        $partner = $params['pid'] ?? '';
        $paidMoney = $params['money'] ?? '';
        // 订单必须属于当前站点与当前回调商品，禁止跨站/跨商品发货。
        if ((int)($order['zid'] ?? 0) !== (int)WEB_ID || ($order['shop'] ?? '') !== $expectedShop) {
            return false;
        }
        if (!in_array($status, array('TRADE_SUCCESS', 'TRADE_FINISHED'), true)) {
            return false;
        }
        if (($params['out_trade_no'] ?? '') !== $order['orderid']) {
            return false;
        }
        if ($partner !== trim((string)$this->epay_config['partner'])) {
            return false;
        }
        if (!is_numeric($paidMoney) || !is_numeric($order['money'])) {
            return false;
        }
        return abs((float)$paidMoney - (float)$order['money']) < 0.0001;
    }

    /**
     * 同步跳回统一处理
     *
     * 易支付同步回调只用于给用户看结果，真实发货以异步通知为准。
     *
     * @return \think\response\View
     */
    private function handleReturn()
    {
        $params = Request::get();
        $notify = new EpayNotify($this->epay_config);

        // 验签通过且订单已支付 → 提示成功
        if ($notify->verifyReturn()) {
            $order = Pays::findByOrderId($params['out_trade_no']);
            if ($order && $order['status'] != 0) {
                return $this->alert('支付成功，感谢您的购买');
            }
        }

        return $this->alert('订单效验失败');
    }


    /**
     * 写一条订单流水
     *
     * @param array $params 回调参数
     * @param array $order  订单记录
     * @return void
     */
    private function addOrderRecord($params, $order)
    {
        Order::add(array(
            'uid' => $order['uid'],
            'type' => $order['type'],
            'orderid' => $params['out_trade_no'],
            'trade_no' => $params['trade_no'] ?? '',
            'time' => date('Y-m-d H:i:s'),
            'name' => $order['name'],
            'money' => $order['money'],
            'status' => 1,
            'zid' => WEB_ID,
        ));
    }


    /**
     * 输出提示页
     *
     * @param string $message 提示内容
     * @return \think\response\View
     */
    private function alert($message)
    {
        View::assign(array(
            'msg' => $message,
            'url' => url('/index/console'),
        ));
        return View::fetch('common/alert');
    }
}
