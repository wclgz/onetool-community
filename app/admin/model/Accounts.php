<?php

namespace app\admin\model;

use think\Model;

class Accounts extends Model
{
    /**
     * 查询站点账号列表
     *
     * @return mixed
     */
    public static function getAccountList()
    {
        $start = (int)input('post.start');
        $length = (int)input('post.length');
        $search = input('post.search') ?: array();

        $self = new static();
        $query = $self->alias('a');
        $query->where('zid', '=', WEB_ID);
        if (!empty($search['uid'])) $query->where('uid', '=',  $search['uid']);
        if (!empty($search['user_id'])) $query->where('user_id', '=',  $search['user_id']);
        if (isset($search['status']) && is_numeric($search['status'])) $query->where('state', '=',  $search['status']);

        if ($result = $query->order('a.addtime desc')->withoutField('data')->limit($start, $length)->select()) {
            return [
                'total' => $query->count('id'),
                'page' => input('post.page'),
                'data' => $result,
            ];
        }
        return false;
    }

    /**
     * 查询全部账号列表（主站）
     *
     * @return mixed
     */
    public static function getAllAccountList()
    {
        $start = (int)input('post.start');
        $length = (int)input('post.length');
        $search = input('post.search') ?: array();

        $self = new static();
        $query = $self->alias('a');

        if (!empty($search['uid'])) $query->where('uid', '=',  $search['uid']);
        if (!empty($search['user_id'])) $query->where('user_id', '=',  $search['user_id']);
        if (isset($search['status']) && is_numeric($search['status'])) $query->where('state', '=',  $search['status']);

        if ($result = $query->order('a.addtime desc')->withoutField('data')->limit($start, $length)->select()) {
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
        if ($self->where('user_id', '=', $id)->where('zid', '=', WEB_ID)->delete()) {
            return true;
        }
        return false;
    }

    /**
     * 按用户 ID 删除
     *
     * @param mixed $uid           用户 UID
     *
     * @return mixed
     */
    public static function delByUserid($uid)
    {
        $self = new static();
        if ($self->where('uid', '=', $uid)->where('zid', '=', WEB_ID)->delete()) {
            return true;
        }
        return false;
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
        if ($self->where('zid', '=', $id)->delete()) {
            return true;
        }
        return false;
    }
    
}