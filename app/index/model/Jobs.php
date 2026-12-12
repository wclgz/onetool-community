<?php
declare (strict_types=1);

namespace app\index\model;

use think\Collection;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\facade\Session;
use think\Model;

class Jobs extends Model
{
    protected $pk = 'id';

    /**
     * 新增记录
     *
     * @param mixed $type          平台类型（netease/bilibili/...）
     * @param mixed $user_id       平台账号 ID
     *
     * @return mixed
     */
    public static function add($type, $user_id)
    {
        $self = new static();
        $tasks = Tasks::getTaskList($type);
        foreach ($tasks as $key => $value) {
            if ($value['vip'] == 1 && empty(Session::get('user.vip_start'))) {
                $self->insert([
                    'uid' => Session::get('user.uid'),
                    'type' => $type,
                    'user_id' => $user_id,
                    'do' => $value['execute_name'],
                    'state' => 0,
                    'nextExecute' => time(),
                    'zid' => WEB_ID,
                ]);
            } else {
                $self->insert([
                    'uid' => Session::get('user.uid'),
                    'type' => $type,
                    'user_id' => $user_id,
                    'do' => $value['execute_name'],
                    'state' => 1,
                    'nextExecute' => time(),
                    'zid' => WEB_ID,
                ]);
            }
        }
    }


    /**
     * refreshJob 管理员后台编辑任务后更新Jobs任务信息
     * @param $type
     * @param $user_id
     * @return void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function refreshJob($type, $user_id)
    {
        $self = new static();
        $tasks = Tasks::getTaskList($type);
        foreach ($tasks as $key => $value) {
            // 存在性按 user_id+do 判断，不带 uid：兼容历史数据 uid 为空导致的重复建任务
            $exists = $self->where('type', $type)->where('user_id', $user_id)->where('do', $value['execute_name'])->find();
            if (!$exists) {
                $self->create([
                    'uid' => Session::get('user.uid'),
                    'type' => $type,
                    'user_id' => $user_id,
                    'do' => $value['execute_name'],
                    'nextExecute' => time(),
                    'zid' => WEB_ID,
                ]);
            }
        }
    }


    /**
     * getJobInfo
     * @param $type
     * @param $user_id
     * @param $do
     * @return Jobs|array|false|mixed|Model
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function getJobInfo($type = null, $user_id = null, $do = null)
    {
        $self = new static();
        if ($result = $self->where('type', $type)->where('user_id', $user_id)->where('do', $do)->where('uid', Session::get('user.uid'))->find()) {
            return $result;
        }
        return false;
    }


    /**
     * updateJob 更新账号后更新任务信息
     * @param $type
     * @return bool
     * @author BadCen
     */
    public static function updateJob($type = null, $user_id = null)
    {
        $self = new static();
        $tasks = Tasks::getTaskList($type);
        // 把因 VIP 过期被停用（state=-1）的任务恢复为启用
        foreach ($tasks as $key => $value) {
            $self->where('type', '=', $type)
                ->where('user_id', '=', $user_id)
                ->where('uid', '=', Session::get('user.uid'))
                ->where('state', '=', -1)
                ->where('do', '=', $value['execute_name'])
                ->update(['state' => 1, 'nextExecute' => time()]);
        }
        return false;
    }


    /**
     * findByUserId
     * @param $user_id
     * @return Jobs|array|false|Model|null
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     * @author BadCen
     */
    public static function findByUserId($type, $user_id)
    {
        $self = new static();
        if ($result = $self->where('user_id', $user_id)->where('type', $type)->where('uid', Session::get('user.uid'))->select()) {
            return $result;
        }
        return false;
    }


    /**
     * switchState
     * @param $user_id
     * @param $do
     * @return Jobs|false
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     * @author BadCen
     */
    public static function switchState($user_id, $do)
    {
        $self = new static();
        // 必须带 uid：防止用他人 user_id 切换别人的任务开关
        $sql = $self->where('user_id', $user_id)->where('do', $do)->where('uid', Session::get('user.uid'));
        if ($ret = $sql->find()) {
            // 显式判断目标状态：位运算在非 0/1 值或字符串场景下结果不可预期
            $newState = ((int)$ret['state'] === 1) ? 0 : 1;
            $result = $sql->update(['state' => $newState]);
            return $result;
        }
        return false;
    }


    /**
     * getUnexecutedList
     * @param null $type
     * @return Jobs[]|array|false|Collection
     * @throws DataNotFoundException&
     * @throws DbException
     * @throws ModelNotFoundException
     * @author BadCen
     */
    public static function getUnexecutedList($type = null, $filter = [])
    {
        $self = new static();
        // 每批执行数量：sys.interval 未配置时默认 5（配 0 会导致任务永不执行）
        $interval = (int)(config('sys.interval') ?: 5);
        $result = $self->where($filter)->where([['type', '=', $type], ['state', '=', 1], ['nextExecute', '<=', time()]])
            ->limit($interval)
            ->select();
        if ($result) {
            return $result;
        }
        return false;
    }


    /**
     * delJob
     * @param $type
     * @param $data
     * @return bool
     * @author BadCen
     */
    public static function delJob($type, $data)
    {
        $self = new static();
        $query = $self->where('type', $type)->where('user_id', $data);
        // 有用户会话时按 uid 限定，防止删除他人任务；调度端无会话则只按 user_id
        if (Session::has('user.uid')) {
            $query->where('uid', '=', Session::get('user.uid'));
        }
        if ($result = $query->delete()) {
            return $result;
        }
        return false;
    }


    /**
     * jobCount 任务数量
     * @return false|int
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     * @author BadCen
     */
    public static function jobCount()
    {
        $self = new static();
        return $self->where('zid', '=', WEB_ID)->count('id');
    }


    /**
     * updateJobInfo 更新任务运行信息
     * @param $user_id
     * @param $type
     * @param array $data
     * @return Jobs|false
     * @author BadCen
     */
    public static function updateJobInfo($do, $user_id, $data = [])
    {
        $self = new static();
        // 调度端（cron/CLI）没有用户会话，不能按 Session uid 过滤，否则 nextExecute 永不推进
        if ($result = $self->where(['do' => $do, 'user_id' => $user_id])->update($data)) {
            return $result;
        }
        return false;
    }

}