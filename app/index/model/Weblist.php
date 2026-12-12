<?php

namespace app\index\model;

use think\Model;

class Weblist extends Model
{
    /**
     * 计算站点已运行天数
     *
     * @return mixed
     */
    public static function start_Time()
    {
        $self = new static();
        $start_time = $self
            ->where('web_id', '=', WEB_ID)
            ->field('start_time')
            ->find();
        if (!$start_time || empty($start_time['start_time'])) {
            return 0;
        }
        $sitestart = strtotime($start_time['start_time']);
        $sitenow = time();
        $sitetime = $sitenow - $sitestart;
        $sitedays = (int)($sitetime / 86400);
        return $sitedays;
    }


}