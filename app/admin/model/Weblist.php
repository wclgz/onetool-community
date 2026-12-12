<?php

namespace app\admin\model;

use app\index\model\Users;
use think\facade\Db;
use think\db\exception\DbException;
use think\middleware\AllowCrossDomain;
use think\Model;

class Weblist extends Model
{

    /**
     * updateByWebid
     * @param $id
     * @param array $data
     * @return bool
     * @author BadCen
     */
    public static function updateByWebid($id, $data = [])
    {
        $self = new static();
        // 只允许站点资料字段，prefix/web_key/uid 等归属和SQL关键字段不得由客户端改写
        $allowed = array_intersect_key($data, array_flip(['webname','title','user_qq','mail','end_time','status']));
        if (!$allowed) return false;
        return ($self->where('web_id', '=', $id)->update($allowed) !== false);
    }

    /**
     * 按站点 ID 查询
     *
     * @param mixed $id            记录 ID
     *
     * @return mixed
     */
    public static function findByWebid($id)
    {
        $self = new static();
        if ($result = $self->where('web_id', '=', $id)->find()) {
            return $result;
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
        if ($self->where('web_id', '=', $id)->delete()) {
            return true;
        }
        return false;
    }

    /**
     * 查询分站列表
     *
     * @return mixed
     */
    public static function getSitesList()
    {
        $self = new static();
        return $self->order('web_id asc')->where('web_id', '<>', 1)->field('web_id,user_id,user_qq,webname,end_time,status')->select();
//        return $self->order('web_id asc')->select();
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
        if ($data['domain'] == $_SERVER['HTTP_HOST']) {
            return resultJson(0, '分站域名不能和主站相同');
        }
        $prefix = get_Prefix() . '_';
        $data['prefix'] = $prefix;
        $data['sup_id'] = WEB_ID;
        $data['web_key'] = getRandStr(16);
        $data['start_time'] = date("Y-m-d H:i:s");
        if (!Users::where('uid', '=', $data['user_id'])->field('uid')->find()) {
            return resultJson(0, '该用户ID不存在');
        } elseif (Weblist::where('user_id', '=', $data['user_id'])->field('web_id')->find()) {
            return resultJson(0, '该用户已经开通过分站');
        } elseif (!check_mail($data['mail'])) {
            return resultJson(0, '站长邮箱格式不正确');
        } else {
            $self = new static();
            if ($webid = $self->field('sup_id,user_id,webname,domain,user_qq,mail,start_time,end_time,prefix,web_key')->insertGetId($data)) {
                Users::where('uid', '=', $data['user_id'])
                    ->update([
                        'power' => 6,
                        'web_id' => $webid
                    ]);
                try {
                    self::initializeSiteSchema($prefix);
                } catch (\Throwable $e) {
                    // 建表失败：回收已创建的站点记录，避免留下无法使用的分站
                    $self->where('web_id', '=', $webid)->delete();
                    return resultJson(0, '分站数据表创建失败：' . $e->getMessage());
                }
                return resultJson(1, '添加分站成功');
            } else {
                return resultJson(1, '添加分站失败');
            }
        }
    }




	


    /** 后台与支付回调共用的分站配置表初始化。 */
    public static function initializeSiteSchema($prefix)
    {
        if (!is_string($prefix) || !preg_match('/^[a-zA-Z0-9]+_$/', $prefix)) {
            throw new \InvalidArgumentException('分站表前缀不合法');
        }
        $sqlFile = root_path() . 'public/static/site.sql';
        if (!is_file($sqlFile)) throw new \RuntimeException('缺少分站初始化 SQL 文件');
        $sqls = str_replace('cloud_', $prefix, file_get_contents($sqlFile));
        foreach (explode(';', $sqls) as $sql) {
            if (trim($sql) !== '') Db::execute(trim($sql));
        }
        $siteCronkey = bin2hex(random_bytes(16));
        Db::execute("INSERT INTO `{$prefix}configs` (`k`, `v`) VALUES ('cronkey', ?) ON DUPLICATE KEY UPDATE `v` = ?", [$siteCronkey, $siteCronkey]);
        return true;
    }
}
