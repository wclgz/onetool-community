<?php

namespace app\index\controller;

use app\index\model\Users;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\facade\Request;
use think\response\Json;

/**
 * 登录/注册 AJAX 接口
 *
 * 对应登录模板里的各表单提交，全部返回 JSON。
 */
class LoginAjax extends Common
{

    /**
     * 登录
     *
     * @return Json
     */
    public function login()
    {
        $data = Request::post();
        return Users::login($data);
    }


    /**
     * 注册
     *
     * @return Json
     */
    public function reg()
    {
        // 注册开关
        if (config('sys.reg_close') == 1) {
            exit('已关闭注册');
        }
        $data = Request::post();
        return Users::reg($data);
    }


    /**
     * 找回密码（发送重置邮件）
     *
     * @return Json
     */
    public function find()
    {
        $data = Request::post();
        return Users::findPass($data);
    }


    /**
     * 重置密码
     *
     * @return Json
     */
    public function reset()
    {
        $data = Request::post();
        return Users::reset($data);
    }


    /**
     * 退出登录
     *
     * @return Json
     */
    public function logout()
    {
        return Users::logout();
    }
}
