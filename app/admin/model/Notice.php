<?php

namespace app\admin\model;

use think\Model;

class Notice extends Model
{
    /**
     * 查询公告列表
     *
     * @return mixed
     */
    public static function getNoticeList()
    {
        $self = new static();
        if ($result = $self->where('zid', '=', WEB_ID)->order('addtime desc ')->select()) {
            return $result;
        }
        return false;
    }

    /**
     * 查询后台公告
     *
     * @return mixed
     */
    public static function getAdminNoticeList()
    {
        $self = new static();
        if ($result = $self->where('type', '=', 2)->order('addtime desc ')->limit(3)->select()) {
            return $result;
        }
        return false;
    }


    /**
     * 按 ID 更新
     *
     * @param mixed $id            记录 ID
     * @param mixed $data          数据数组
     *
     * @return mixed
     */
    public static function updateByid($id, $data)
    {
        $self = new static();
        // 只允许更新白名单字段：调用方传入的 do/id 等非字段键会触发 fields not exists
        $data = array_intersect_key((array)$data, array_flip(['type', 'title', 'content', 'sort']));
        if (array_key_exists('content', $data)) $data['content'] = \app\service\HtmlSanitizer::clean($data['content']);
        if (array_key_exists('title', $data)) $data['title'] = strip_tags((string)$data['title']);
        if (!$data) {
            return false;
        }
        return ($self->where('id', '=', $id)->where('zid', '=', WEB_ID)->update($data) !== false);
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
        // 必须带 zid：防止删到其它站点的公告
        if ($self->where('id', '=', $id)->where('zid', '=', WEB_ID)->delete()) {
            return true;
        }
        return false;
    }

    /**
     * 新增记录
     *
     * @param mixed $data          数据数组
     *
     * @return mixed
     */
    public static function add($data)
    {
        $self = new static();
        // 只取白名单字段：fields_strict 下多余字段会直接抛 fields not exists
        $data = array_intersect_key((array)$data, array_flip(['type', 'title', 'content', 'sort']));
        if (array_key_exists('content', $data)) $data['content'] = \app\service\HtmlSanitizer::clean($data['content']);
        if (array_key_exists('title', $data)) $data['title'] = strip_tags((string)$data['title']);
        $data['zid'] = WEB_ID;
        $data['addtime'] = time();
        if ($self->field('type,title,content,sort,addtime,zid')->insert($data)) {
            return resultJson(1,'添加成功');
        }
        return resultJson(0,'添加失败');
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
}