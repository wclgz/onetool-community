<?php

namespace app\index\model;

use app\service\DgService;
use app\service\CredentialBox;
use think\Model;
use think\facade\Session;

class Pays extends Model
{
    /**
     * 余额购买 VIP
     *
     * @param mixed $data          数据数组
     *
     * @return mixed
     */
    public static function YpayVip($data)
    {
        Users::updateMyInfo(); //更新用户信息
        $shop = $data['shop'] ?? '';
        $shopid = $data['shopid'] ?? '';
        $allowed = array('vip' => array(1,2,3,4), 'quota' => array(1,2,3,4));
        if (!isset($allowed[$shop]) || !in_array((int)$shopid, $allowed[$shop], true)) {
            return resultJson(0, '商品规格不正确');
        }
        $res_price = config('sys.' . $shop . '_price_' . $shopid);
        if (!is_numeric($res_price) || (float)$res_price <= 0) {
            return resultJson(0, '商品价格未配置或不正确');
        }
        if ($res_price <= Session::get('user.money')) {
            //开通时间
            $vip_start = date('Y-m-d H:i:s');
            //计算开通的vip时长
            // 已过期日期不能作为续费基准，必须从当前时间开始
            $vipBase = max(time(), strtotime(Session::get('user.vip_end') ?? '') ?: time());
            $vip_end = date("Y-m-d", strtotime("+" . is_Vip_Day($data['shopid']) . " day", $vipBase));
            // 原子扣款：余额不足或并发重复下单不会使余额变负
            // dec() 只是递增值标记，必须用 ->update() 终止才会真正执行扣款
            $charged = Users::where('uid', '=', Session::get('user.uid'))
                ->where('web_id', '=', WEB_ID)
                ->where('money', '>=', $res_price)
                ->dec('money', $res_price)
                ->update();
            if (!$charged) {
                return resultJson(0, '余额不足或订单处理中，请重试');
            }
            // 只更新 VIP 字段：money 已由上面的原子扣款处理，
            // 再用 Session 快照覆盖会抹掉并发扣款/充值回调的结果
            $up_user = Users::where('uid', '=', Session::get('user.uid'))
                ->field('vip_start,vip_end')
                ->update([
                    'vip_start' => $vip_start,
                    'vip_end' => $vip_end,
                ]);
            if ($up_user !== false) {
                Users::updateMyInfo();
                return resultJson(1, '开通会员成功，感谢您的购买', ['success' => '']);
            }
            Users::where('uid', '=', Session::get('user.uid'))->where('web_id', '=', WEB_ID)->inc('money', $res_price)->update();
            return resultJson(0, '购买失败，扣款已退回');
        } else {
            return resultJson(0, '您的账户余额不足，请先充值或选择其它支付方式', ['success' => 'money','error' => '交易取消']);
        }
    }

    /**
     * 余额购买配额
     *
     * @param mixed $data          数据数组
     *
     * @return mixed
     */
    public static function YpayQuota($data)
    {
        Users::updateMyInfo(); //更新用户信息
        $shop = $data['shop'] ?? '';
        $shopid = $data['shopid'] ?? '';
        $allowed = array('vip' => array(1,2,3,4), 'quota' => array(1,2,3,4));
        if (!isset($allowed[$shop]) || !in_array((int)$shopid, $allowed[$shop], true)) {
            return resultJson(0, '商品规格不正确');
        }
        $res_price = config('sys.' . $shop . '_price_' . $shopid);
        if (!is_numeric($res_price) || (float)$res_price <= 0) {
            return resultJson(0, '商品价格未配置或不正确');
        }
        if ($res_price <= Session::get('user.money')) {
            //获取购买配额数量
            $res_peie = is_Quota_Num($data['shopid']);
            // dec() 只是递增值标记，必须用 ->update() 终止才会真正执行扣款
            $charged = Users::where('uid', '=', Session::get('user.uid'))
                ->where('web_id', '=', WEB_ID)
                ->where('money', '>=', $res_price)
                ->dec('money', $res_price)
                ->update();
            if (!$charged) {
                return resultJson(0, '余额不足或订单处理中，请重试');
            }
            // 配额用原子自增（inc 必须配 update() 终止才会真正执行）
            $up_user = Users::where('uid', '=', Session::get('user.uid'))
                ->where('web_id', '=', WEB_ID)
                ->inc('quota', $res_peie)
                ->update();
            if ($up_user !== false) {
                Users::updateMyInfo(); //更新用户信息
                return resultJson(1, '购买额度成功，感谢您的购买', ['success' => '']);
            }
            Users::where('uid', '=', Session::get('user.uid'))->where('web_id', '=', WEB_ID)->inc('money', $res_price)->update();
            return resultJson(0, '购买失败，扣款已退回');
        } else {
            return resultJson(0, '您的账户余额不足，请先充值或选择其它支付方式', ['success' => 'money','error' => '交易取消']);
        }
    }

    /**
     * 创建在线支付订单
     *
     * @param mixed $data          数据数组
     *
     * @return mixed
     */
    public static function Submit_Pay($data)
    {
        if (($data['pay_type'] ?? '') === 'alipay') {
            return resultJson(0, '支付宝支付暂未配置完成，请选择易支付或联系管理员');
        }
        Users::updateMyInfo(); //更新用户信息
        $self = new static();
        switch ($data['shop'] ?? '') {
            case 'vip':
                // 规格白名单：只允许 1-4（月/季/半年/年）
                if (!in_array((int)($data['shopid'] ?? 0), array(1, 2, 3, 4), true)) {
                    return resultJson(0, '商品规格不正确');
                }
                $name = is_Vip_Month($data['shopid']) . '杯快乐水';
                $res_money = config('sys.vip_price_' . $data['shopid']); //计算价格
                if (!is_numeric($res_money) || (float)$res_money <= 0) {
                    return resultJson(0, '商品价格未配置');
                }
                break;
            case 'quota':
                if (!in_array((int)($data['shopid'] ?? 0), array(1, 2, 3, 4), true)) {
                    return resultJson(0, '商品规格不正确');
                }
                $name = is_Quota_Num($data['shopid']) . '份快乐';
                $res_money = config('sys.quota_price_' . $data['shopid']); //计算价格
                if (!is_numeric($res_money) || (float)$res_money <= 0) {
                    return resultJson(0, '商品价格未配置');
                }
                break;
            case 'agent':
                if (!in_array((int)($data['shopid'] ?? 0), array(1, 2, 3), true)) {
                    return resultJson(0, '商品规格不正确');
                }
                $name = '快乐' . is_Agent_Name($data['shopid']);
                $res_money = config('sys.agent_price_' . $data['shopid']); //计算价格
                if (!is_numeric($res_money) || (float)$res_money <= 0) {
                    return resultJson(0, '商品价格未配置');
                }
                break;
            case 'money':
                $amount = $data['shopid'] ?? '';
                if (!is_numeric($amount) || (float)$amount <= 0 || (float)$amount > 1000 || !preg_match('/^\d+(?:\.\d{1,2})?$/', (string)$amount)) {
                    return resultJson(0, '充值金额须为 0.01 至 1000 元，最多两位小数');
                }
                $name = $amount . '元';
                $res_money = $amount;
                if ($res_money > 1000) {
                    return resultJson(0, '请输入小于1000的充值金额');
                }
                break;
            case 'site':
                if (!in_array((int)($data['shopid'] ?? 0), [1,2,3,4], true)) return resultJson(0, '分站规格不正确');
                $res_money = config('sys.site_price_' . $data['shopid']);
                if (!is_numeric($res_money) || (float)$res_money <= 0) return resultJson(0, '分站价格未配置或不正确');
                // 分站前缀/域名格式校验：前缀只能是字母数字下划线，域名必须是合法主机名
                if (empty($data['prefix']) || !preg_match('/^[a-zA-Z0-9]{2,10}$/', (string)$data['prefix'])) {
                    return resultJson(0, '分站前缀只能是 2-10 位字母或数字');
                }
                if (empty($data['domain']) || !preg_match('/^[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/', (string)$data['domain'])) {
                    return resultJson(0, '分站域名格式不正确');
                }
                $siteUrl = $data['prefix'] . '.' . $data['domain'];
                $name = $data['webname'] . "（{$siteUrl}）";
                if ($siteUrl == $_SERVER['HTTP_HOST']) {
                    return resultJson(0,'分站域名不能和主站相同');
                } elseif (Weblist::where('user_id', '=', Session::get('user.uid'))->field('web_id')->find()){
                    return resultJson(0,'您已经开通过分站');
                } elseif (Weblist::where('domain', '=', $siteUrl)->find()) {
                    return resultJson(0,'该域名前缀已被使用');
                }
                $site_info = array('prefix' => $data['prefix'], 'domain' => $data['domain'], 'webname' => $data['webname']);
                $pay_data = json_encode($site_info);
                break;
            case 'dg':
                $dgService = new DgService();
                $api_money = $dgService->checkAfford($data['type'], $data['month']);
                if (!$api_money) return resultJson(0, '平台余额不足，无法下单，请联系网站客服');
                $type = match ($data['type']) {
                    '0' => 'all',
                    '1' => 'player',
                    '2' => 'sign'
                };
                $name = 'QQ ('.$data['uin'].') 下单' . is_Dg_type($type) . '等级代练 ' . is_Dg_month($data['month']);
                $res_money = config('sys.dg_' . $type . '_price_' . $data['month']); //计算价格
                if(!is_numeric($res_money) || (float)$res_money <= 0) return resultJson(0, '商品价格错误');
                $pay_data = CredentialBox::encryptJson(array_intersect_key((array)$data['data'], array_flip(['uin','pwd','server_key','server','type','month'])));
                break;
            default:
                return resultJson(0, '商品类型不支持');
        }
        $insert = [
            'uid' => Session::get('user.uid'),
            'qq' => Session::get('user.qq'),
            'orderid' => date("YmdHis") . strtoupper(bin2hex(random_bytes(8))),
            'addtime' => date('Y-m-d H:i:s'),
            'name' => $name,
            'money' => $res_money,
            'type' => $data['pay_type'],
            'shop' => $data['shop'],
            'shopid' => $data['shopid'],
            'data'=> $pay_data ?? [],
            'zid' => WEB_ID
        ];
        $orderId = $self->insertGetId($insert);
        if ($orderId) {
            $row = $self->where('id', '=', $orderId)->find();
            if (config('sys.alipay_api') == 2 && $data['pay_type'] == 'alipay') {
                $pay_url = '/index/alipay/submit?orderid=' . $row['orderid'] . '&type=' . $data['pay_type'] . '';
            } else {
                $pay_url = '/index/epay/submit?orderid=' . $row['orderid'] . '&type=' . $data['pay_type'] . '';
            }
            return resultJson('1', '订单创建成功，是否现在前往付款？', ['success' => $pay_url, 'error' => '交易取消']);
        }
    }


    /**
     * findByOrderId
     * @param $orderid
     * @return Pays|array|false|Model|null
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     * @author BadCen
     */
    public static function findByOrderId($orderid)
    {
        $self = new static();
        if ($result = $self->where('orderid', '=', $orderid)->where('zid', '=', WEB_ID)->find()) {
            return $result;
        } else {
            return false;
        }
    }


    /**
     * updateByOrderId
     * @param $orderid
     * @param $data
     * @return Pays|false
     * @author BadCen
     */
    public static function updateByOrderId($orderid, $data)
    {
        $self = new static();
        if ($result = $self->where('orderid', '=', $orderid)->where('status', '=', 0)->update($data)) {
            return $result;
        } else {
            return false;
        }
    }
}