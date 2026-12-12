<?php

namespace app\index\model;

use app\service\CredentialBox;
use think\facade\Session;
use think\Model;
use think\facade\Db;

class Accounts extends Model
{
    /**
     * 新增记录
     *
     * @param mixed $type          平台类型（netease/bilibili/...）
     * @param mixed $user_id       平台账号 ID
     * @param mixed $data          数据数组
     *
     * @return mixed
     */
    public static function add($type = null, $user_id = null, $data = [])
    {
        $self = new static();
        $query = $self->where('type', '=', $type)
            ->where('user_id', '=', $user_id)
            ->where('uid', '=', Session::get('user.uid'));
        if ($query->find()) {
            $adata = serialize(CredentialBox::encryptFields($data)); // 序列化数组
            $data = [
                'addtime' => date('Y-m-d H:i:s'),
                'state' => 1,
            ];
            $data = array_merge($data, ['data' => $adata]);
            $query->update($data);
            Jobs::updateJob($type, $user_id);
            return resultJson(1, '更新成功');
        } else {
            if (Session::get('user.quota') > Accounts::getMyAccountNum()) {
                $a_data = serialize(CredentialBox::encryptFields($data)); // 序列化数组
                $data = [
                    'uid' => Session::get('user.uid'),
                    'type' => $type,
                    'user_id' => $user_id,
                    'addtime' => date('Y-m-d H:i:s'),
                    'zid' => WEB_ID
                ];
                $data = array_merge($data, ['data' => $a_data]);
                Db::transaction(function () use ($self, $data, $type, $user_id) {
                    $self->insert($data);
                    Jobs::add($type, $user_id);
                });
                return resultJson(1, '登录成功');
            } else {
                return resultJson(0, '账号配额不足，请先购买挂机配额后再试');
            }
        }
    }

    /**
     * 新增/更新收款码
     *
     * @param mixed $type          平台类型（netease/bilibili/...）
     * @param mixed $user_id       平台账号 ID
     * @param mixed $data          数据数组
     *
     * @return mixed
     */
    public static function addQrcode($type = null, $user_id = null, $data = [])
    {
        $self = new static();
        $query = $self->where('type', '=', $type)
            ->where('user_id', '=', $user_id)
            ->where('uid', '=', Session::get('user.uid'));
        if ($query->find()) {
            $adata = serialize(CredentialBox::encryptFields($data)); // 序列化数组
            $data = [
                'addtime' => date('Y-m-d H:i:s'),
                'state' => 1,
            ];
            $data = array_merge($data, ['data' => $adata]);
            $query->update($data);
            return resultJson(1, '更新成功');
        } else {
            if (Session::get('user.quota') > Accounts::getMyAccountNum()) {
                $a_data = serialize(CredentialBox::encryptFields($data)); // 序列化数组
                $data = [
                    'uid' => Session::get('user.uid'),
                    'type' => $type,
                    'user_id' => $user_id,
                    'addtime' => date('Y-m-d H:i:s'),
                    'zid' => WEB_ID
                ];
                $data = array_merge($data, ['data' => $a_data]);
                $self->insert($data);
                return resultJson(1, '添加成功');
            } else {
                return resultJson(0, '账号配额不足，请先购买挂机配额后再试');
            }
        }
    }

    /**
     * 查询当前用户的列表
     *
     * @param mixed $type          平台类型（netease/bilibili/...）
     *
     * @return mixed
     */
    public static function getMyList($type)
    {
        $self = new static();
        if ($result = $self->where('type', '=', $type)->where('uid', Session::get('user.uid'))->order('addtime desc')->select()) {
            return $result;
        }
        return false;
    }

    /**
     * 按平台账号 ID 查询（带 uid 属主）
     *
     * @param mixed $user_id       平台账号 ID
     *
     * @return mixed
     */
    public static function findByUserId($user_id)
    {
        $self = new static();
        if ($result = $self->where('user_id', $user_id)->where('uid', Session::get('user.uid'))->find()) {
            return $result;
        }
        return false;
    }

    /**
     * 按平台账号 ID 删除（带 uid 属主）
     *
     * @param mixed $user_id       平台账号 ID
     *
     * @return mixed
     */
    public static function delByUserId($user_id)
    {
        $self = new static();
        if($result = $self->where('user_id', $user_id)->where('uid', Session::get('user.uid'))->delete()){
            return $result;
        }
        return false;
    }

    /**
     * 删除收款码（带 uid 属主）
     *
     * @param mixed $user_id       平台账号 ID
     *
     * @return mixed
     */
    public static function delQrcodeByUserId($user_id)
    {
        $self = new static();
        if($result = $self->where('type','qrcode')->where('user_id', $user_id)->where('uid', Session::get('user.uid'))->delete()){
            return $result;
        }
        return false;
    }

    /**
     * 统计当前用户账号数
     *
     * @return mixed
     */
    public static function getMyAccountNum()
    {
        $self = new static();
        $result = $self->where('uid', '=', Session::get('user.uid'))->select()->count('id');
        return $result;
    }

    /**
     * 统计站点账号总数
     *
     * @return mixed
     */
    public static function accountCount()
    {
        $self = new static();
        $result = $self->where('zid', '=', WEB_ID)->select()->count('id');
        return $result;
    }
    

    /**
     * 按 user_id 删除账号记录（系统内部清理用）
     *
     * 注意：仅在计划任务发现账号记录已不存在时清理残留，不对普通用户开放；
     * 普通删除请使用 delByUserId（带 uid 属主校验）。
     *
     * @param string $id 平台账号 ID
     * @return int|false
     */
    public static function delById($id)
    {
        $self = new static();
        if ($result = $self->where('user_id', $id)->delete()) {
            return $result;
        }
        return false;
    }
}