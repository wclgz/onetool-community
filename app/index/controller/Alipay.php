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
 * 支付宝支付控制器
 *
 * 处理支付宝当面付（扫码支付）的下单与异步/同步回调：
 *   submit()  支付入口（校验支付方式）
 *   Pay()     组装订单并生成收款码页面
 *   Notify()  异步回调（支付宝服务器 → 本站）
 *   Return()  同步跳回（用户付款后浏览器跳转）
 *
 * 密钥与账号从 cloud_configs 表读取：
 *   sys.alipay_appid / sys.alipay_public_key / sys.alipay_private_key
 */
class Alipay
{

    /** @var array 支付宝 SDK 配置 */
    private $alipay_config;


    /**
     * 初始化：从站点配置组装支付宝参数
     */
    public function __construct()
    {
        // 异步通知地址：当前域名 + /index/alipay/Notify
        $notifyUrl = request()->scheme() . '://' . $_SERVER['HTTP_HOST'] . url('Alipay/Notify');

        $this->alipay_config = array(
            'sign_type' => 'RSA2',
            'alipay_public_key' => config('sys.alipay_public_key'),
            'merchant_private_key' => config('sys.alipay_private_key'),
            'charset' => 'UTF-8',
            'gatewayUrl' => 'https://openapi.alipay.com/gateway.do',
            'app_id' => config('sys.alipay_appid'),
            'notify_url' => $notifyUrl,
        );
    }


    /**
     * 支付入口：校验 URL 上的 type 参数
     *
     * @return \think\response\View
     */
    public function submit()
    {
        // 当前支付宝回调与发货尚未实现，禁用下单入口，避免用户付款后无商品
        return $this->alert('支付宝支付暂未配置完成，请联系管理员');
    }


    /**
     * 生成下单表单/收款码
     *
     * @param string $orderid 订单号
     * @param string $name    商品名
     * @param string $price   金额
     * @param string $shop    业务类型（vip/quota/agent/money/site/dg）
     * @param string $addtime 附加时间
     * @return string 支付表单 HTML
     */
    public function Pay($orderid, $name, $price, $shop, $addtime)
    {
        $notifyUrl = request()->scheme() . '://' . $_SERVER['HTTP_HOST'] . url('Alipay/Notify');

        $config = $this->alipay_config;
        $config['notify_url'] = $notifyUrl;

        // 1. 组装订单内容（商户订单号、金额、标题）
        $builder = new AlipayTradePrecreateContentBuilder();
        $builder->setOutTradeNo($orderid);
        $builder->setTotalAmount($price);
        $builder->setSubject($name);

        // 2. 调支付宝 SDK 生成收款码/表单
        $service = new AlipayTradeService($config);
        $result = $service->qrPay($builder);

        // 3. 输出支付页面
        return $result;
    }


    /**
     * 异步回调（POST）
     *
     * @return string success / fail
     */
    public function Notify()
    {
        $params = Request::post();
        if (empty($params)) {
            return 'fail';
        }

        // 未实现完整验签/发货前，不能向支付宝返回成功导致停止重试
        return 'fail';
    }


    /**
     * 同步跳回（GET）
     *
     * @return \think\response\View
     */
    public function Return()
    {
        $params = Request::get();

        // 只有已支付（status=2）的订单才算成功
        $order = Order::where('orderid', '=', $params['orderid'] ?? '')
            ->where('status', '=', 2)
            ->find();

        if (!$order) {
            return $this->alert('订单效验失败');
        }

        return $this->alert('支付成功');
    }


    /**
     * VIP 购买异步回调
     *
     * @param array $data 回调数据
     * @return string
     */
    public function vip_Notify($data)
    {
        $service = new AlipayTradeService($this->alipay_config);
        // 验签通过后给用户加 VIP（逻辑同 epay/vip_Notify）
        return 'fail';
    }


    /**
     * 配额购买异步回调
     *
     * @param array $data
     * @return string
     */
    public function quota_Notify($data)
    {
        $service = new AlipayTradeService($this->alipay_config);
        return 'fail';
    }


    /**
     * 代理购买异步回调
     *
     * @param array $data
     * @return string
     */
    public function agent_Notify($data)
    {
        $service = new AlipayTradeService($this->alipay_config);
        return 'fail';
    }


    /**
     * 余额充值异步回调
     *
     * @param array $data
     * @return string
     */
    public function money_Notify($data)
    {
        $service = new AlipayTradeService($this->alipay_config);
        return 'fail';
    }


    /**
     * 站点续费异步回调
     *
     * @param array $data
     * @return string
     */
    public function site_Notify($data)
    {
        $service = new AlipayTradeService($this->alipay_config);
        return 'fail';
    }


    /**
     * 代购异步回调
     *
     * @param array $data
     * @return string
     */
    public function dg_Notify($data)
    {
        $service = new AlipayTradeService($this->alipay_config);
        return 'fail';
    }


    /**
     * 查询订单支付状态（供前端轮询）
     *
     * @return \think\response\Json
     */
    public function getShop()
    {
        $tradeNo = trim(input('get.trade_no'));

        $order = Order::where('orderid', '=', $tradeNo)
            ->where('status', '=', 2)
            ->find();

        if (!$order) {
            return json(array('code' => -1022, 'message' => '未支付'));
        }

        return json(array('code' => 1, 'message' => '已支付'));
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
