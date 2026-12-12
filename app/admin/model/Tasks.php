<?php

namespace app\admin\model;

use think\Model;

class Tasks extends Model
{
    /**
     * 查询全部任务定义
     *
     * @return mixed
     */
    public function getAllTask()
    {
        return $this->order('type', 'asc')
            ->select();
    }

    /**
     * 按 ID 查询
     *
     * @param mixed $id            记录 ID
     *
     * @return mixed
     */
    public function getById($id)
    {
        if ($result = $this->where('id', '=', $id)->find()) {
            return $result;
        }
        return false;
    }

    /**
     * 新增任务定义
     *
     * @param mixed $data          数据数组
     *
     * @return mixed
     */
    public function addTask($data = [])
    {
        if ($result = $this->insert([
            'type' => $data['type'],
            'name' => $data['name'],
            'describe' => $data['describe'],
            'icon' => $data['icon'],
            'execute_name' => $data['execute_name'],
            'more' => $data['more'] ?? '',
            'vip' => $data['vip'] ?? 0,
            'time' => date('Y-m-d H:i:s'),
        ])) {
            return $result;
        }
        return false;
    }
}