<?php

namespace app\index\model;

use think\Model;

class Order extends Model
{

    /**
     * add
     * @param $data
     * @return bool|int|string
     */
    public static function add($data)
    {
        $self = new static();
        $tradeNo = (string)($data['trade_no'] ?? '');
        if ($tradeNo !== '' && $self->where('trade_no', '=', $tradeNo)->find()) return true;
        try {
            return $self->insert($data) !== false;
        } catch (\think\db\exception\DbException $e) {
            return $tradeNo !== '' && (bool)$self->where('trade_no', '=', $tradeNo)->find();
        }
    }
}