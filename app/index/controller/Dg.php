<?php

namespace app\index\controller;

use app\service\DgService;
use think\exception\ValidateException;
use think\facade\Request;

/**
 * 代购（Dg）前台控制器
 *
 * 只做参数收集与结果返回，业务逻辑全部在 DgService。
 * 云端地址配置：sys.dg_api；功能开关：sys.is_qqdg。
 */
class Dg extends Common
{
    /** 代购需要登录，且所有管理操作由服务层校验账号归属 */
    protected $middleware = ["app\middleware\CheckLoginUser"];

    /**
     * 服务器列表
     *
     * @param DgService $dgService 自动注入
     * @return \think\response\Json
     */
    public function getServers(DgService $dgService)
    {
        return json($dgService->getServers());
    }


    /**
     * 国家/区服列表
     *
     * @param DgService $dgService
     * @return \think\response\Json
     */
    public function getCountries(DgService $dgService)
    {
        return json($dgService->getCountries());
    }


    /**
     * 价格/项目列表
     *
     * @param DgService $dgService
     * @return \think\response\Json
     */
    public function price(DgService $dgService)
    {
        return json($dgService->getProjects());
    }


    /**
     * 下单购买
     *
     * @param DgService $dgService
     * @return \think\response\Json
     */
    public function buy(DgService $dgService)
    {
        $data = Request::post();
        try {
            validate([
                'uin|QQ号' => 'require|number',
                'pwd|密码' => 'require',
                'type|类型' => 'require',
                'month|时长' => 'require|number',
            ])->check($data);
        } catch (ValidateException $e) {
            return json(array('code' => 0, 'message' => $e->getMessage()));
        }
        return json($dgService->buy(
            $data['uin'],
            $data['pwd'],
            $data['server'] ?? '',
            $data['type'],
            $data['month']
        ));
    }


    /**
     * 登录代购账号
     *
     * @param DgService $dgService
     * @return \think\response\Json
     */
    public function login(DgService $dgService)
    {
        $data = Request::post();
        return json($dgService->login(
            $data['uin'] ?? '',
            $data['login_type'] ?? 'pwd',
            $data['step'] ?? 'normal',
            $data['ticket'] ?? '',
            $data['rand'] ?? '',
            $data['code'] ?? ''
        ));
    }


    /**
     * 短信验证
     *
     * @param DgService $dgService
     * @return \think\response\Json
     */
    public function sms(DgService $dgService)
    {
        $data = Request::post();
        return json($dgService->sms(
            $data['uin'] ?? '',
            $data['step'] ?? '1',
            $data['ticket'] ?? '',
            $data['rand'] ?? '',
            $data['phone'] ?? ''
        ));
    }


    /**
     * 修改手机号
     *
     * @param DgService $dgService
     * @return \think\response\Json
     */
    public function changePhone(DgService $dgService)
    {
        $data = Request::post();
        return json($dgService->changePhone(
            $data['uin'] ?? '',
            $data['phone'] ?? '',
            $data['phone_area'] ?? '86'
        ));
    }


    /**
     * 修改密码
     *
     * @param DgService $dgService
     * @return \think\response\Json
     */
    public function changePassword(DgService $dgService)
    {
        $data = Request::post();
        return json($dgService->changePassword($data['uin'] ?? '', $data['password'] ?? ''));
    }


    /**
     * 修改服务器
     *
     * @param DgService $dgService
     * @return \think\response\Json
     */
    public function changeServer(DgService $dgService)
    {
        $data = Request::post();
        return json($dgService->changeServer($data['uin'] ?? '', $data['server'] ?? ''));
    }


    /**
     * 修改续费时间
     *
     * @param DgService $dgService
     * @return \think\response\Json
     */
    public function changeTiming(DgService $dgService)
    {
        $data = Request::post();
        return json($dgService->changeTiming($data['uin'] ?? '', $data['timing'] ?? ''));
    }


    /**
     * 修改代购设置
     *
     * @param DgService $dgService
     * @return \think\response\Json
     */
    public function changeSetting(DgService $dgService)
    {
        $data = Request::post();
        return json($dgService->changeSetting(
            $data['uin'] ?? '',
            $data['type'] ?? '',
            $data['status'] ?? 0
        ));
    }


    /**
     * 修改订单状态
     *
     * @param DgService $dgService
     * @return \think\response\Json
     */
    public function changeStatus(DgService $dgService)
    {
        $data = Request::post();
        return json($dgService->changeStatus($data['uin'] ?? '', $data['status'] ?? 0));
    }


    /**
     * 手动执行一次任务
     *
     * @param DgService $dgService
     * @return \think\response\Json
     */
    public function run(DgService $dgService)
    {
        $data = Request::post();
        return json($dgService->run($data['uin'] ?? ''));
    }
}
