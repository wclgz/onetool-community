<?php

namespace app\index\model;

use think\Model;
use think\facade\Session;

class TaskLogs extends Model
{
    /**
     * 分页查询任务日志
     *
     * @param mixed $type          平台类型（netease/bilibili/...）
     * @param mixed $user_id       平台账号 ID
     *
     * @return mixed
     */
    public static function searchLogs($type, $user_id)
    {
        $self = new static();
        // 日志没有 uid/zid 列：先通过账号表验证目标确属当前用户和本站
        if (!Accounts::where('type', '=', $type)->where('user_id', '=', $user_id)->where('uid', '=', Session::get('user.uid'))->where('zid', '=', WEB_ID)->find()) {
            return false;
        }
        if ($result = $self->order('id desc')->where('type', '=', $type)->where('user_id', '=', $user_id)->limit(50)->select()) {
            $total = count($result);
            $i = 0;
            foreach ($result as &$row) {
                $row['seq'] = $total - $i;
                $i++;
            }
            unset($row);
            return $result;
        }
        return false;
    }

    /**
     * 删除指定平台任务日志
     *
     * @param mixed $type          平台类型（netease/bilibili/...）
     * @param mixed $user_id       平台账号 ID
     *
     * @return mixed
     */
    public static function deleteLogs($type, $user_id)
    {
        $self = new static();
        // 用户删除账号时调用：先确认该账号确属当前用户，防止用他人 user_id 清掉别人的日志
        if (Session::has('user.uid') && !Accounts::where('type', '=', $type)->where('user_id', '=', $user_id)->where('uid', '=', Session::get('user.uid'))->find()) {
            return false;
        }
        if ($result = $self->where('type', '=', $type)->where('user_id', '=', $user_id)->delete() !== false) {
            return $result;
        }
        return false;
    }
    
    /**
     * 按账号 ID 删除任务日志
     *
     * @param mixed $user_id       平台账号 ID
     *
     * @return mixed
     */
    public static function deleteLogsById($user_id)
    {
        $self = new static();
        // 日志表没有 zid 列：先确认该账号属于当前站点，再删除，防止跨站清日志
        $owned = Accounts::where('user_id', '=', $user_id)->where('zid', '=', WEB_ID)->find();
        if (!$owned) {
            return false;
        }
        if ($result = $self->where('user_id', '=', $user_id)->delete() !== false) {
            return $result;
        }
        return false;
    }

    /**
     * 写入任务日志
     *
     * @param mixed $data          数据数组
     *
     * @return mixed
     */
    public static function operateLog($data = [])
    {
        $self = new static();
        // 任务名转换：找不到任务记录时保留原始 execute_name（find() 可能返回 null，先判空）
        $taskName = Tasks::where('type', '=', $data['type'])->where('execute_name', '=', $data['do'])->find();
        $data['do'] = $taskName ? ($taskName['name'] ?? $data['do']) : $data['do'];
        $insert = [
            'type' => $data['type'],
            'user_id' => $data['user_id'],
            'do' => $data['do'],
            'response' => is_scalar($data['response']) ? (string)$data['response'] : json_encode($data['response'], JSON_UNESCAPED_UNICODE),
            'addtime' => date('Y-m-d H:i:s'),
        ];
        if ($self->field('type,user_id,do,response,addtime')->insert($insert)) {
            return true;
        }
        return false;
    }

    /**
     * 写入任务执行日志
     *
     * @param mixed $type          平台类型（netease/bilibili/...）
     * @param mixed $user_id       平台账号 ID
     * @param mixed $do            任务执行名
     * @param mixed $response      响应
     *
     * @return mixed
     */
    public static function operateExecuteLog($type, $user_id, $do, $response)
    {
        $self = new static();
        // 任务名转换：找不到任务记录时保留原始 execute_name
        $taskName = Tasks::where('type', '=', $type)->where('execute_name', '=', $do)->find();
        $do = $taskName ? ($taskName['name'] ?? $do) : $do;
        $insert = [
            'type' => $type,
            'user_id' => $user_id,
            'do' => $do,
            'response' => is_scalar($response) ? (string)$response : json_encode($response, JSON_UNESCAPED_UNICODE),
            'addtime' => date('Y-m-d H:i:s'),
        ];
        if ($self->field('type,user_id,do,response,addtime')->insert($insert)) {
            return true;
        }
        return false;
    }
}