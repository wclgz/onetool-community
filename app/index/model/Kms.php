<?php

namespace app\index\model;

use think\Collection;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\facade\Db;
use think\facade\Session;
use think\Model;
use think\response\Json;

class Kms extends Model
{

    /**
     * activate 卡密激活
     * @param $data
     * @return Json|void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     * @author BadCen
     */
    public static function activate($data)
    {
        $self = new static();
        $row = $self->where('km', $data['km'])->where('zid', '=', WEB_ID)->find();
        if (!$row) {
            return resultJson(-1, '系统不存在这张卡密，请检查是否输入错误!');
        } else {
            switch ($row['type']) {
                case 'vip':
                    if ($row['useid'] == 0) {
                        $user = Users::findByUid(Session::get('user.uid'));
                        $vip_start = date("Y-m-d"); //VIP开通时间
                        //计算应开通时间
                        if ($user['vip_end']) {
                            $vip_end = date("Y-m-d", strtotime("+" . $row['value'] . " day", strtotime($user['vip_end'])));
                            $message = '恭喜您通过卡密成功续费会员，到期时间：' . $vip_end . '';
                        } else {
                            $vip_end = date("Y-m-d", strtotime("+" . $row['value'] . " day"));
                            $message = '恭喜您通过卡密成功开通会员，到期时间：' . $vip_end . '';
                        }
                        //修改卡密信息（useid=0 条件保证原子性，防止并发重复核销；zid 隔离防跨站）
                        $up_kms = $self->where('km', '=', $data['km'])
                            ->where('zid', '=', WEB_ID)
                            ->where('useid', '=', 0)
                            ->update([
                                'useid' => Session::get('user.uid'),
                                'usetime' => date("Y-m-d H:i:s")
                            ]);
                        if (!$up_kms) return resultJson(-1, '该卡密已经被使用');
                        $up_user = Users::where('uid', '=', Session::get('user.uid'))->where('web_id', '=', WEB_ID)
                            ->update(['vip_start' => $vip_start, 'vip_end' => $vip_end]);
                        if ($up_user !== false) return resultJson(1, $message);
                        $self->where('id', '=', $row['id'])->where('useid', '=', Session::get('user.uid'))->update(['useid' => 0, 'usetime' => null]);
                        return resultJson(0, '权益发放失败，卡密已恢复，请重试');
                    } else {
                        return resultJson(-1, '该卡密已经被使用');
                    }
                    break;
                case 'quota':
                    if ($row['useid'] == 0) {
                        // 先原子核销卡密（useid=0 条件保证只有一个请求能成功），成功后再发配额
                        $up_kms = $self->where('km', '=', $data['km'])
                            ->where('zid', '=', WEB_ID)
                            ->where('useid', '=', 0)
                            ->update([
                                'useid' => Session::get('user.uid'),
                                'usetime' => date("Y-m-d H:i:s")
                            ]);
                        if (!$up_kms) {
                            return resultJson(-1, '该卡密已经被使用');
                        }
                        // 配额原子自增（inc 必须配 update() 终止才会真正执行）
                        $up_user = Users::where('uid', '=', Session::get('user.uid'))
                            ->where('web_id', '=', WEB_ID)
                            ->inc('quota', $row['value'])
                            ->update();
                        $now_quota = Users::where('uid', '=', Session::get('user.uid'))->value('quota');
                        if ($up_user !== false) {
                            return resultJson(1, '恭喜您成功通过卡密购买了：' . $row['value'] . '个配额，当前配额：' . $now_quota . '个');
                        }
                        $self->where('id', '=', $row['id'])->where('useid', '=', Session::get('user.uid'))->update(['useid' => 0, 'usetime' => null]);
                        return resultJson(0, '权益发放失败，卡密已恢复，请重试');
                    } else {
                        return resultJson(-1, '该卡密已经被使用');
                    }
                    break;
                case 'agent':
                    if ($row['useid'] == 0) {
                        if (Session::get('user.agent') >= $row['value']) {
                            return resultJson(0, '兑换权限小于或等于当前权限');
                        }
                        // 先原子核销卡密，成功后再开通代理权限（顺序不能反，否则核销失败也发了权限）
                        $up_kms = $self->where('km', '=', $data['km'])
                            ->where('zid', '=', WEB_ID)
                            ->where('useid', '=', 0)
                            ->update([
                                'useid' => Session::get('user.uid'),
                                'usetime' => date("Y-m-d H:i:s")
                            ]);
                        if (!$up_kms) {
                            return resultJson(-1, '该卡密已经被使用');
                        }
                        $up_user = Users::where('uid', '=', Session::get('user.uid'))
                            ->where('web_id', '=', WEB_ID)
                            ->update([
                                'agent' => $row['value'],
                            ]);
                        //成功返回信息
                        if ($up_user) {
                            return resultJson(1, '恭喜您通过卡密成功购买了：' . is_Agent_Name($row['value']) . '，代理后台权限已开通！');
                        }
                        $self->where('id', '=', $row['id'])->where('useid', '=', Session::get('user.uid'))->update(['useid' => 0, 'usetime' => null]);
                        return resultJson(0, '权益发放失败，卡密已恢复，请重试');
                    } else {
                        return resultJson(-1, '该卡密已经被使用');
                    }
                    break;
                default:
                    return resultJson(-1, '卡密类型错误，请联系管理员');
            }
        }
    }


    /**
     * agent_add 代理卡密生成
     * @param $data
     * @return Json|void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     * @author BadCen
     */
    public static function agent_add($data)
    {
        Users::updateMyInfo(); //更新用户信息
        // 购买数量必须为正整数且不超过 999
        if (empty($data['num']) || !is_numeric($data['num']) || $data['num'] <= 0 || $data['num'] > 999) {
            return resultJson(0, '购买数量必须为 1-999 之间的整数');
        }
        switch ($data['type']) {
            case 'vip':
            case 'quota':
            case 'agent':
                // 商品规格白名单：防止任意 value 拼出 null 价格导致免费生成
                $allowValues = array(
                    'vip' => array(1, 2, 3, 4, 5, 6),
                    'quota' => array(1, 2, 3, 4),
                    'agent' => array(1, 2, 3),
                );
                if (!in_array((int)($data['value'] ?? 0), $allowValues[$data['type']] ?? array(), true)) {
                    return resultJson(0, '商品规格不正确');
                }
                // 权限校验必须在任何扣款/生成之前
                if ($data['type'] === 'agent' && Session::get('user.agent') <= (int)$data['value']) {
                    return resultJson(0, '权限不足');
                }
                $oprice = $data['num'] * (float)config('sys.' . $data['type'] . '_price_' . $data['value'] . '');
                $zk = config('sys.agent_give_z_' . Session::get('user.agent') . '');
                $price = round($oprice * $zk / 10, 2);
                if (!is_numeric($price) || $price < 0) {
                    return resultJson(0, '商品价格不正确');
                }
                // 原子扣款：余额不足或并发重复下单都不会使余额变负
                $charged = Users::where('uid', '=', Session::get('user.uid'))
                    ->where('web_id', '=', WEB_ID)
                    ->where('money', '>=', $price)
                    ->dec('money', $price)
                    ->update();
                if (!$charged) {
                    return resultJson(0, '余额不足或订单处理中，请重试');
                }
                $up_user = true;
                    if ($data['type'] == 'vip') {
                        $value = is_Vip_Day($data['value']);
                    } elseif ($data['type'] == 'quota') {
                        $value = is_Quota_Num($data['value']);
                    } elseif ($data['type'] == 'agent') {
                        $value = $data['value'];
                    }
                    for ($i = 0; $i < $data['num']; $i++) {
                            $km = getRandStr();
                            $km_data[] = [
                                'uid' => Session::get('user.uid'),
                                'type' => $data['type'],
                                'km' => $km,
                                'value' => $value,
                                'addtime' => date("Y-m-d H:i:s"),
                                'zid' => WEB_ID
                            ];
                        }
                        $km_data = array_chunk($km_data, 1000);
                        foreach ($km_data as $datas) {
                            $i++;
                            Db::table('cloud_kms')->insertAll($datas);
                        }
                        $list = Kms::where('uid', '=', Session::get('user.uid'))
                            ->where('type', $data['type'])
                            ->order('addtime desc')
                            ->limit($data['num'])
                            ->select();
                        $success = '';
                        $copy = '';
                        foreach ($list as $k => $v) {
                            $success .= '<p class="fs-lg fw-semibold mb-1">' . $v['km'] . '</p>';
                            $copy .= $v['km'] . "\n";
                        }
                        return resultJson(1, '生成成功', ['km' => $success, 'copy' => $copy]);
                break;
            default:
                return resultJson(0, '参数错误');
        }
    }


    /**
     * getMyList 获取代理生成卡密列表
     * @param null $type
     * @param null $state
     * @return Kms[]|array|Collection
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     * @author BadCen
     */
    public static function getMyList($type = null, $state = null)
    {
        $self = new static();
        $query = $self->alias('a');
        $query->where('a.uid', '=', Session::get('user.uid'));
        if (!empty($type)) {
            $query->where('type', '=', $type);
        }
        if (!empty($state) && $state == 'used') {
            $query->where('useid', '<>', 0);
        }
        return $query->select();
    }

    /**
     * 后台分页查询卡密
     *
     * @return mixed
     */
    public static function getKmList()
    {
        $start = (int)input('post.start');
        $length = (int)input('post.length');
        $search = input('post.search');

        $self = new static();
        $query = $self->alias('a');
        $query->where('zid', '=', WEB_ID);
        $search = $search ?: array();
        if (!empty($search['km'])) $query->where('km', '=',  $search['km']);
        if (!empty($search['type'])) $query->where('type', '=',  $search['type']);
        if (isset($search['status']) && is_numeric($search['status'])) {
            $search['status'] == 0 ? $query->where('useid', '=', 0) : $query->where('useid', '<>', 0);
        }

        if ($result = $query->order('a.id desc')->limit($start, $length)->select()) {
            return [
                'total' => $query->count('id'),
                'page' => input('post.page'),
                'data' => $result,
            ];
        }
        return false;
    }

    /**
     * 按 ID 删除
     *
     * @param mixed $id            记录 ID
     *
     * @return mixed
     */
    public static function delByid($id)
    {
        $self = new static();
        if ($self->where('id', '=', $id)->where('zid', '=', WEB_ID)->delete()) {
            return true;
        }
        return false;
    }

    /**
     * 后台生成卡密
     *
     * @param mixed $data          数据数组
     *
     * @return mixed
     */
    public static function admin_add($data)
    {
        $self = new static();
        // 数量校验：防止 0/负数/超大值
        if (empty($data['num']) || !is_numeric($data['num']) || $data['num'] <= 0 || $data['num'] > 999) {
            return resultJson(0, '购买数量必须为 1-999 之间的整数');
        }
        // 规格白名单：防止任意 value 生成 null 天数/配额
        $allowValues = array(
            'vip' => array(1, 2, 3, 4, 5, 6),
            'quota' => array(1, 2, 3, 4),
            'agent' => array(1, 2, 3),
        );
        if (!isset($allowValues[$data['type']]) || !in_array((int)($data['value'] ?? 0), $allowValues[$data['type']], true)) {
            return resultJson(0, '商品规格不正确');
        }
        switch ($data['type']) {
            case 'vip':
            case 'quota':
            case 'agent':
                if ($data['type'] == 'vip') {
                    $value = is_Vip_Day($data['value']);
                } elseif ($data['type'] == 'quota') {
                    $value = is_Quota_Num($data['value']);
                } elseif ($data['type'] == 'agent') {
                    $value = $data['value'];
                }
                // 后台生成卡密属于管理行为，与管理员个人余额无关
                {
                    for ($i = 0; $i < $data['num']; $i++) {
                        $km = getRandStr();
                        $km_data[] = [
                            'uid' => Session::get('user.uid'),
                            'type' => $data['type'],
                            'km' => $km,
                            'value' => $value,
                            'addtime' => date("Y-m-d H:i:s"),
                            'zid' => WEB_ID
                        ];
                    }
                    $km_data = array_chunk($km_data, 1000);
                    foreach ($km_data as $datas) {
                        $i++;
                        Db::table('cloud_kms')->insertAll($datas);
                    }
                    $list = Kms::where('uid', '=', Session::get('user.uid'))
                        ->where('type', $data['type'])
                        ->order('addtime desc')
                        ->limit($data['num'])
                        ->select();
                    $success = '';
                    $copy = '';
                    foreach ($list as $k => $v) {
                        $success .= '<p class="fs-lg fw-semibold mb-1">' . $v['km'] . '</p>';
                        $copy .= $v['km'] . "\n";
                    }
                    return resultJson(1, '生成成功', ['km' => $success, 'copy' => $copy]);
                }
                break;
            default:
                return resultJson(0, '参数错误');
        }
    }

    /**
     * 清空已使用卡密
     *
     * @return mixed
     */
    public static function AdminDelUse()
    {
        $self = new static();
        if ($self->where('useid', '<>', 0)->where('zid', '=', WEB_ID)->delete()) {
            return true;
        }
        return false;
    }
    
    /**
     * 清空未使用卡密
     *
     * @return mixed
     */
    public static function AdminDelNotUse()
    {
        $self = new static();
        if ($self->where('useid', '=', 0)->where('zid', '=', WEB_ID)->delete()) {
            return true;
        }
        return false;
    }
    

}