<?php
namespace app\index\controller;
use app\service\CredentialBox;
use app\index\model\Accounts;
use app\index\model\Users;
use app\index\model\Weblist;
use netease\Qrcode;
use think\facade\View;
class Index extends Common {
    /**
     * 空方法兜底
     *
     * @return mixed
     */
public function _empty() {

}
    /**
     * 入口：按 cronkey 校验后调度未执行任务
     *
     * @return mixed
     */
public function index() {
if (config('web.index_mode') == 2) {
$html = '<html lang="en"><frameset framespacing="0" border="0" rows="0" frameborder="0"><frame name="main" src="' . config('web.index_url') . '" scrolling="auto" noresize></frameset></html>';
echo $html;
} else {
$data = array();
$data['timeCount'] = Weblist::start_Time();
$data['userCount'] = Users::userCount();
$data['users'] = Users::where('web_id', '=', WEB_ID)->order('login_time desc')->limit(4)->select();
View::assign($data);
$template = config('web.index_template');
return View::fetch('index/' . $template . '/index');
}
}
    /**
     * 收款码页面
     *
     * @param mixed $name          名称
     *
     * @return mixed
     */
public function qrcode($name=null) {
        // 收款码落地页：按账号配置的收款地址，按客户端 UA 分流到微信/支付宝/QQ
        $account=Accounts::where('type','qrcode')->where('user_id','=',$name)->find();
        if(!$account){
            $data=array('msg'=>'收款码不存在或已删除','url'=>'/index/index');
            View::assign($data);
            exit(View::fetch('common/alert'));
        }
        $res_data=CredentialBox::unserializeAccount($account['data']) ?: array();
        $ua=$_SERVER['HTTP_USER_AGENT'] ?? '';
        if(strpos($ua,'MicroMessenger')!==false || strpos($ua,'QQ/')!==false){
            // 微信/QQ 内展示收款码页面
            $data=array(
                'type'=>strpos($ua,'MicroMessenger')!==false?'wechat':'qq',
                'url'=>strpos($ua,'MicroMessenger')!==false?($res_data['wechat_url'] ?? ''):($res_data['qq_url'] ?? ''),
                'name'=>$res_data['name'] ?? '',
            );
            View::assign($data);
            exit(View::fetch('index/default/qrcode'));
        }
        if(strpos($ua,'AlipayClient')!==false){
            // 支付宝内直接跳转收款链接
            header('location: ' . ($res_data['alipay_url'] ?? '/index/index'));
            exit();
        }
        // 普通浏览器展示全部收款方式
        $data=array(
            'type'=>'all',
            'wechat_url'=>$res_data['wechat_url'] ?? '',
            'alipay_url'=>$res_data['alipay_url'] ?? '',
            'qq_url'=>$res_data['qq_url'] ?? '',
            'name'=>$res_data['name'] ?? '',
        );
        View::assign($data);
        return View::fetch('index/default/qrcode');
    }
    /**
     * 生成收款码图片
     *
     * @param mixed $text
     *
     * @return mixed
     */
public function createQrcode($text) {
ob_clean();
$qr = new Qrcode();
$qr->png($text, false, 'L', 5, 2);
$content = ob_get_clean();
header('Content-length: ' . strlen($content));
echo $content;
}
}