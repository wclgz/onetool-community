<?php

namespace app\admin\model;

use think\Model;

class Jobs extends Model
{

    /**
     * 按 ID 删除
     *
     * @param mixed $id            记录 ID
     *
     * @return mixed
     */
    public static function delByid($user_id)
    {
        $self = new static();
        // 参数是平台账号 user_id；带 zid：分站站长不能删主站数据
        return ($self->where('user_id', '=', $user_id)->where('zid', '=', WEB_ID)->delete() !== false);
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
        // 带 zid：分站站长不能删主站数据
        return ($self->where('uid', '=', $uid)->where('zid', '=', WEB_ID)->delete() !== false);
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
        if ($self->where('zid', '=', $id)->delete() !== false) {
            return true;
        }
        return false;
    }


    /**
     * 关联Tasks表
     */
    public function tasks()
    {
        return $this->hasOne(Tasks::class, 'execute_name', 'do');
    }


    /**
     * 获取任务数据
     */
    public function getJobs($type = '', $execute_name = '')
    {
        return $this->hasWhere('tasks')
            ->where('Tasks.type', '=', $type)
            ->where('do', '=', $execute_name)
            ->select();
    }
}