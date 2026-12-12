<?php
declare (strict_types = 1);

namespace app\index\model;

use think\Model;

class Tasks extends Model
{


    /**
     * getTaskList
     * @param null $type
     * @return Tasks[]|array|false|\think\Collection
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     * @author BadCen
     */
    public static function getTaskList($type = null)
    {
        $self = new static();
        if ($result = $self->where('type',  '=', $type)->where('state', '=', 1)->order('order asc')->select()) {
            return $result;
        }
        return false;
    }


    /**
     * 判断任务是否需要 VIP
     *
     * @param mixed $name          名称
     * @param mixed $type          平台类型（netease/bilibili/...）
     *
     * @return mixed
     */
    public static function checkTaskPower($name, $type = '')
    {
        $self = new static();
        $query = $self->where('execute_name', '=', $name)->where('type', '=', $type)->find();
        if (!$query) {
            return false;
        }
        if ($query['vip'] == 1) {
            return true;
        }
        return false;
    }

}