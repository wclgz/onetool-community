<?php
namespace tieba;
use GuzzleHttp\Client;
use GuzzleHttp\Pool;
use GuzzleHttp\Psr7\Request;
class TiebaHelper{
    public $msg=[];
    public $cookiezt;
    protected $signNumber;
    private $referrer="https://wappass.baidu.com/passport/login?clientfrom=native&tpl=tb&login_share_strategy=choice&client=android&adapter=3&t=1485501702555&act=bind_mobile&loginLink=0&smsLoginLink=0&lPFastRegLink=0&fastRegLink=1&lPlayout=0&loginInitType=0";

    /** @var string 百度 BDUSS 登录凭证 */
    protected $bduss = '';


    /** @var string 请求 Cookie */
    protected $cookie = '';


    /**
     * 初始化
     *
     * @param array $userInfo 账号信息（含 bduss）
     */
    public function __construct($userInfo=[]){
        if(!empty($userInfo['bduss'])){
            $this->bduss=$userInfo['bduss'];
            $this->cookie="BDUSS=" .$userInfo['bduss'];
        }
    }

    /**
     * 统一 HTTP 请求入口（curl 封装）
     *
     * @param string $url     请求地址
     * @param mixed  $post    POST 数据（0 = GET）
     * @param int    $referer 是否带 Referer
     * @param string $cookie  Cookie
     * @param array  $header  额外请求头
     * @param int    $ua      自定义 UA
     * @param int    $nobaody 是否只要响应头
     * @return string 原始响应（含响应头）
     */
    private function get_curl($url,$post=0,$referer=1,$cookie=0,$header=0,$ua=0,$nobaody=0){
        $ch=curl_init();
        curl_setopt($ch,CURLOPT_URL,$url);
        // BDUSS 是登录凭证，必须校验证书
        curl_setopt($ch,CURLOPT_SSL_VERIFYPEER,true);
        curl_setopt($ch,CURLOPT_SSL_VERIFYHOST,2);
        $httpheader=array();
        $httpheader[]="Accept:application/json";
        $httpheader[]="Accept-Encoding:gzip,deflate,sdch";
        $httpheader[]="Accept-Language:zh-CN,zh;q=0.8";
        $httpheader[]="Connection:close";
        curl_setopt($ch,CURLOPT_HTTPHEADER,$httpheader);
        if($post){
            if(is_array($post))$post=http_build_query($post);
            curl_setopt($ch,CURLOPT_POST,1);
            curl_setopt($ch,CURLOPT_POSTFIELDS,$post);
        }
        if($header){
            curl_setopt($ch,CURLOPT_HEADER,TRUE);
        }
        if($cookie){
            curl_setopt($ch,CURLOPT_COOKIE,$cookie);
        }
        if($referer){
            curl_setopt($ch,CURLOPT_REFERER,"https://wappass.baidu.com/");
        }
        if($ua){
            curl_setopt($ch,CURLOPT_USERAGENT,$ua);
        }
        else{
            curl_setopt($ch,CURLOPT_USERAGENT,'Mozilla/5.0 (Linux; Android 4.4.2; H650 Build/KOT49H) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/30.0.0.0 Mobile Safari/537.36');
        }
        if($nobaody){
            curl_setopt($ch,CURLOPT_NOBODY,1);
        }
        curl_setopt($ch,CURLOPT_TIMEOUT,10);
        curl_setopt($ch,CURLOPT_ENCODING,"gzip");
        curl_setopt($ch,CURLOPT_RETURNTRANSFER,1);
        $ret=curl_exec($ch);
        curl_close($ch);
        return $ret;
    }


    /**
     * 获取百度扫码登录二维码
     *
     * @return array
     */
    public function getqrcode(){
        $url='https://passport.baidu.com/v2/api/getqrcode?lp=pc&gid=07D9D20-91EB-43D8-8553-16A98A0B24AA&apiver=v3&tt=' . time(). '0000&callback=callback';
        $data=$this->get_curl($url,0,'https://passport.baidu.com/v2/?login');
        preg_match('/callback\((.*?)\)/',$data,$match);
        $arr=json_decode($match[1] ?? '',true);
        if(is_array($arr)&&array_key_exists('errno',$arr)&&$arr['errno']==0){
            return resultArray(0,'获取二维码成功',['imgurl'=>$arr['imgurl'],'sign'=>$arr['sign'],'link'=>'https://wappass.baidu.com/wp/?qrlogin&t=' . time(). '&error=0&sign=' . $arr['sign']. '&cmd=login&lp=pc&tpl=&uaonly=']);
        }
        else{
            return resultArray($arr['errno'],'获取二维码失败');
        }
    }
    /**
     * 轮询扫码结果并完成登录
     *
     * @param string $sign 二维码标识（getqrcode 返回）
     * @return array 登录结果（含 uid/bduss/ptoken/stoken）
     */
    public function qrlogin($sign){
        if(empty($sign))return array('code'=>-1,'msg'=>'sign不能为空');
        $url='https://passport.baidu.com/channel/unicast?channel_id=' . $sign . '&tpl=pp&gid=07D9D20-91EB-43D8-8553-16A98A0B24AA&apiver=v3&tt=' . time(). '0000&callback=callback';
        $data=$this->get_curl($url,0,'https://passport.baidu.com/v2/?login');
        if(!$data){
            return resultArray(-2,'登录失败，请先完成验证或重新获取二维码后再试');
        }
        preg_match('/callback\((.*?)\)/',$data,$match);
        $arr=json_decode($match[1],true);
        if(array_key_exists('errno',$arr)&&$arr['errno']==0){
            $arr=json_decode($arr['channel_v'],true);
            $data=$this->get_curl('https://passport.baidu.com/v2/api/bdusslogin?bduss=' . $arr['v']. '&u=https%3A%2F%2Fpassport.baidu.com%2F&qrcode=1&tpl=pp&apiver=v3&tt=' . time(). '0000&callback=callback',0,'https://passport.baidu.com/v2/?login',0,1);
            preg_match('/callback\((.*?)\)/',$data,$match);
            $arr=json_decode($match[1],true);
            if(array_key_exists('errInfo',$arr)&&$arr['errInfo']['no']=='0'){
                $data=str_replace('=deleted','',$data);
                preg_match('!BDUSS=(.*?);!i',$data,$bduss);
                preg_match('!PTOKEN=(.*?);!i',$data,$ptoken);
                preg_match('!STOKEN=(.*?);!i',$data,$stoken);
                if(empty($bduss[1])||empty($ptoken[1])||empty($stoken[1])){
                    return resultArray(-1,'登录凭证不完整，请重试');
                }
                $cookie="BDUSS=" .$bduss[1]. "; PTOKEN=" .$ptoken[1]. "; STOKEN=" .$stoken[1];
                $ua='Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/99.0.4844.74 Safari/537.36 Edg/99.0.1150.46';
                $_data=$this->get_curl('https://tieba.baidu.com/mo/q/sync',0,0,$cookie,0,$ua);
                $_arr=json_decode($_data,true);
                if(($_arr['error'] ?? '')=='success' && !empty($_arr['data']['user_id'])){
                    $uid=$_arr['data']['user_id'];
                    $info=$this->getUserid($arr['data']['userName'] ?? '');
                }
                else{
                    return resultArray(-1,'获取用户ID失败');
                }
                $portrait = is_array($info) ? ($info['data']['portrait'] ?? '') : '';
                return resultArray(0,'登录成功',['uid'=>$uid,'user'=>$arr['data']['userName'] ?? '','displayname'=>$arr['data']['displayname'] ?? '','mail'=>$arr['data']['mail'] ?? '','phone'=>$arr['data']['phoneNumber'] ?? '','bduss'=>$bduss[1],'ptoken'=>$ptoken[1],'stoken'=>$stoken[1],'avatar'=>'//gss0.bdstatic.com/6LZ1dD3d1sgCo2Kml5_Y_D3/sys/portrait/item/' . $portrait]);
            }
            elseif(array_key_exists('errInfo',$arr)){
                return resultArray($arr['errInfo']['no'],$arr['errInfo']['msg']);
            }
            else{
                return resultArray('-1','登录失败，原因未知');
            }
        }
        elseif(array_key_exists('errno',$arr)){
            return resultArray($arr['errno'],'');
        }
        else{
            return resultArray('-1','登录失败，原因未知');
        }
    }
    /**
     * 按用户名查用户信息（头像等）
     *
     * @param string $uname 百度用户名
     * @return array|false
     */
    private function getUserid($uname){
        $ua='Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/99.0.4844.74 Safari/537.36 Edg/99.0.1150.46';
        $data=$this->get_curl('https://tieba.baidu.com/home/get/panel?ie=utf-8&un=' . urlencode($uname),0,0,0,0,$ua);
        $arr=json_decode($data,true);
        if(!empty($arr['data'])){
            return $arr;
        }
        else{
            return false;
        }
    }
    /**
     * 贴吧每日签到（并发签到所有已关注的贴吧）
     *
     * 登录态失效时置 cookiezt，由上层（cron）走账号失效流程。
     *
     * @return void
     */
    public function sign(){
        $tieba_list=$this->get_tieba_list();
        if($tieba_list['code']==0){
            $bars=$tieba_list['data']['like_forum'];
            $tbs=$tieba_list['data']['itb_tbs'];
            $client=new Client(['verify'=>true]);
            $requests=function($bars,$tbs){
                // 必须走 HTTPS，BDUSS 不能明文传输
                $uri='https://c.tieba.baidu.com/c/c/forum/sign';
                foreach($bars as $bar){
                    $headers=['content-type'=>'application/x-www-form-urlencoded','cookie'=>$this->cookie];
                    $post="kw=" .urlencode($bar['forum_name']). "&tbs=" .$tbs. "&sign=" . md5("kw=" .$bar['forum_name']. "tbs=" .$tbs. "tiebaclient!!!");
                    yield new Request('POST',$uri,$headers,$post);
                }
            }
            ;
            $success=0;
            $failed=0;
            $pool=new Pool($client,$requests($bars,$tbs),['concurrency'=>16,
                'fulfilled'=>function($response) use (&$success){
                    $success++;
                },
                'rejected'=>function($reason) use (&$failed){
                    $failed++;
                },
            ]);
            $promise=$pool->promise();
            $promise->wait();
            $message="签到完成：成功" . $success. "个，失败" . $failed. "个（共" . count($bars). "个贴吧）";
            $this->msg[]=$message;
            // 全部成功且至少签到一个才算成功，部分失败按失败记录
            return array('code' => ($success>0 && $failed==0) ? 1 : 0, 'message' => $message);
        }
        else{
            // 登录态失效：置 cookiezt 让上层走账号失效流程（不用 exit，避免中断进程）
            $this->cookiezt=1;
            $this->msg[]="获取用户信息失败";
            return array('code' => 0, 'message' => '获取用户信息失败');
        }
    }
    /**
     * 获取用户关注的贴吧列表（含 tbs 签到令牌）
     *
     * @return array
     */
    public function get_tieba_list(){
        $url='https://tieba.baidu.com/mo/q/newmoindex';
        $data=$this->get_curl($url,0,0,$this->cookie);
        $arr=json_decode($data,true);
        // 必须是合法数组且 no==0 才算成功（原条件恒真导致错误响应也当成功）
        if(is_array($arr) && isset($arr['no']) && $arr['no']==0 && isset($arr['data'])){
            return resultArray(0,'获取贴吧列表成功',$arr['data']);
        }
        else{
            $this->msg[]="获取贴吧列表失败";
            return resultArray(-1,'获取贴吧列表失败');
        }
    }
}