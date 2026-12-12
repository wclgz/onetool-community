<?php

namespace bilibili;

class BiliHelper extends Bilibili
{
    /** @var int 登录态失效标记（1=失效，cron 据此走账号失效流程） */
    public $cookiezt = 0;
    /*
     * 初始化
     */
    public function __construct($mid = null, $mid_md5 = null, $token = null, $csrf = null, $access_key = null, $config = [])
    {
        parent::__construct($mid, $mid_md5, $token, $csrf, $access_key, $config);
    }


    /**
     * 全局配置占位任务
     *
     * 这不是挂机执行任务，而是任务列表里的"全局配置"项（cron 已排除不执行），
     * 保留以兼容后台任务列表展示与开关逻辑。
     *
     * @return array
     */
    public function globalroom()
    {
        return array('code' => 1, 'message' => '全局配置项（无需执行）');
    }


    /**
     * 批量执行子任务并汇总
     *
     * @param mixed $tasks
     *
     * @return mixed
     */
    private function runBatch(array $tasks)
    {
        $messages = array();
        $allOk = true;
        foreach ($tasks as $task) {
            $r = $task();
            $messages[] = $r['message'] ?? '';
            if (($r['code'] ?? 0) != 1) {
                $allOk = false;
            }
        }
        return array('code' => $allOk ? 1 : 0, 'message' => implode('；', $messages));
    }

    /*
     * 漫画签到、分享
     */
    public function manga()
    {
        return $this->runBatch(array(
            function () { return parent::manga_sign(); },
            function () { return parent::manga_share(); },
        ));
    }

    /*
     * 双端领取日常/周常礼包
     */
    public function dailybag()
    {
        return $this->runBatch(array(
            function () { return parent::dailyBagAPP(); },
            function () { return parent::dailyBagPC(); },
        ));
    }

    /*
     * 双端心跳 (姥爷直播经验)
     */
    public function doubleheart()
    {
        return $this->runBatch(array(
            function () { return parent::webHeart(); },
            function () { return parent::appHeart(); },
        ));
    }

    /*
     * 友爱社签到
     */
    public function groupsignIn()
    {
        $groups = parent::getGroupList();
        if ($groups['code'] == 0) {
            return $groups;
        }
        $messages = array();
        // getGroupList 成功时返回 ['code'=>1,'data'=>友爱社数组]
        foreach ($groups['data'] ?? array() as $group) {
            $res = parent::signInGroup($group);
            $messages[] = $res['message'] ?? '';
        }
        return array('code' => 1, 'message' => implode('；', $messages));
    }

    /*
     * 日常心跳每日礼包礼物
     */

    /*
     * 直播每日任务(签到、观看)
     */
    public function dailytask()
    {
        $data = parent::check_daily();
        if (isset($data['data']['sign_info'])) {
            return parent::sign_info($data['data']['sign_info']);
        } else {
            return array('code' => 0, 'message' => '每日任务检查失败!' . ($data['message'] ?? ''));
        }
    }

    /*
     * 银瓜子兑换硬币
     */
    public function Silver2Coin()
    {
        return $this->runBatch(array(
            function () { return parent::pcSilver2coin(); },
            function () { return parent::appSilver2coin(); },
        ));
    }


}