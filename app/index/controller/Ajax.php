<?php
namespace app\index\controller;
use app\service\CredentialBox;
use app\index\model\Accounts;
use app\index\model\Captcha;
use app\index\model\Jobs;
use app\index\model\Kms;
use app\index\model\Pays;
use app\index\model\TaskLogs;
use app\index\model\Tasks;
use app\index\model\Users;
use app\index\validate\Sport;
use bilibili\Bilibili;
use bilibili\BiliHelper;
use iqiyi\Iqiyi;
use mihoyo\Mihoyo;
use netease\Netease;
use netease\Qrcode;
use qq\QHelper;
use think\Image;
use Zxing\QrReader;
use sport\Step;
use think\facade\Filesystem;
use xiaoheihe\BlackBox;
use think\exception\ValidateException;
use think\facade\Request;
use think\facade\Session;
use tieba\TiebaHelper;
class Ajax extends Common{
    protected $middleware=["app\middleware\CheckLoginUser","app\middleware\CheckAjaxRequest",];
    /**
     * netease 操作
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
    public function netease($act=null){
        switch($act){
            case 'add':$data=Request::post();
            $do=new Netease();
            if(($data['username'] ?? '')!==''&&($data['password'] ?? '')!==''){
                $login=$do->login($data['username'] ?? '',md5($data['password'] ?? ''));
                if(($login['code'] ?? 0)==200){
                    $data=array_merge($login['data']);
                    if(Accounts::where('user_id','=',$data['user_id'] ?? '')->where('uid','<>',Session::get('user.uid'))->find()){
                        return resultJson(-1,'系统已存在该账号，无法继续添加');
                    }
                    else{
                        $data+=['uid'=>Session::get('user.uid'),'type'=>'netease','user_id'=>$data['user_id'] ?? ''];
                        try{
                            validate(\app\index\validate\Accounts::class)->scene('add')->check($data);
                        }
                        catch(ValidateException $e){
                            return resultJson(-1,$e->getMessage());
                        }
                        return Accounts::add('netease',$data['user_id'] ?? '',$data);
                    }
                }
                else{
                    return resultJson(0,$login['message']);
                }
            }
            else{
                return resultJson(0,'参数错误');
            }
            break 1;
            case 'getQrimg':$do=new Netease();
            $qr=new Qrcode();
            $unikey=$do->get_qr_key();
            ob_start();
            $qr->png('http://music.163.com/login?codekey=' . $unikey,false,QR_ECLEVEL_L,8,4);
            $image_url=base64_encode(ob_get_contents());
            ob_end_clean();
            return resultJson(1,'获取二维码成功',['key'=>$unikey,'qrimg'=>$image_url]);
            break 1;
            case 'qrLogin':$do=new Netease();
            $data=Request::post();
            $qrlogin=$do->qrLogin($data['key'] ?? '');
            if(($qrlogin['code'] ?? 0)==200){
                $data=array_merge($qrlogin['data']);
                if(Accounts::where('user_id','=',$data['user_id'] ?? '')->where('uid','<>',Session::get('user.uid'))->find()){
                    return resultJson(-1,'系统已存在该账号，无法继续添加');
                }
                else{
                    $data+=['uid'=>Session::get('user.uid'),'type'=>'netease','user_id'=>$data['user_id'] ?? ''];
                    return Accounts::add('netease',$data['user_id'] ?? '',$data);
                }
            }
            else{
                return resultJson($qrlogin['code'],$qrlogin['message']);
            }
            break 1;
            case 'delete':$user_id=Request::post('user_id');
            if(!Accounts::delByUserId($user_id)){
                return resultJson(0,'账号不存在或删除失败');
            }
            Jobs::delJob('netease',$user_id);
            TaskLogs::deleteLogs('netease',$user_id);
            return resultJson(1,'删除成功');
            break 1;
            case 'set':
            $ownerUserId = Request::post('user_id');
            if (!Accounts::where('user_id', '=', $ownerUserId)->where('uid', '=', Session::get('user.uid'))->where('zid', '=', WEB_ID)->find()) {
                return resultJson(0, '非法操作');
            }
            $act=Request::post('act');
            switch($act){
                case 'zt':$data=Request::post();
                Jobs::refreshJob('netease',$data['user_id'] ?? '');
                if(Tasks::checkTaskPower($data['do'],'netease')&&empty(Session::get('user.vip_start'))){
                    return resultJson(-1,'您需要开通VIP会员才可以使用该功能');
                }
                if(Jobs::switchState($data['user_id'] ?? '',$data['do'] ?? '')){
                    return resultJson(1,'修改成功');
                }
                else{
                    return resultJson(0,'修改失败');
                }
                break 1;
                case 'timing':$data=Request::post();
                if(!preg_match('/^\d{1,2}:\d{2}$/', trim($data['timing'] ?? ''))){
                    return resultJson(0,'定时格式不正确，应为 HH:mm');
                }
                if(Jobs::where('type','=','netease')->where('user_id','=',$data['user_id'] ?? '')->where('uid','=',Session::get('user.uid'))->whereNotNull('lastExecute')->find()){
                    Accounts::where('type','=','netease')->where('user_id','=',$data['user_id'] ?? '')->update(['timing'=>$data['timing'] ?? '']);
                    Jobs::where('type','=','netease')->where('user_id','=',$data['user_id'] ?? '')->where('uid','=',Session::get('user.uid'))->update(['nextExecute'=>calc_next_execute($data['timing'] ?? '')]);
                    return resultJson(1,'保存成功');
                }
                else{
                    return resultJson(0,'请先等待系统执行后再设定挂机时间');
                }
                break 1;
                default:$data=Request::post();
                $config=serialize(json_decode($data['config'] ?? '', true) ?: []);
                if(Jobs::where('type','=','netease')->where('user_id','=',$data['user_id'] ?? '')->where('uid','=',Session::get('user.uid'))->where('do','=',$data['do'] ?? '')->update(['data'=>$config])!==false){
                    return resultJson(1,'保存成功');
                }
                else{
                    return resultJson(0,'保存失败');
                }
                break 1;
            }
            break 1;
            case 'logs':$user_id=Request::param('user_id');
            return json(TaskLogs::searchLogs('netease',$user_id) ?: array());
            break 1;
            case 'reExecute':$user_id=Request::post('user_id');
            $account=Accounts::where('user_id','=',$user_id)->find();
            if(empty(config('sys.reExecute_time'))||config('sys.reExecute_time')==null){
                $reExecute_time=300;
            }
            else{
                $reExecute_time=config('sys.reExecute_time');
            }
            if($account && Session::get('user.uid')==$account['uid']){
                $query=Jobs::where('user_id','=',$user_id)->where('type','=','netease')->where('uid','=',Session::get('user.uid'))->where('state','=',1);
                if(count($query->select())==0){
                    return resultJson(1,'没有需要补挂的任务');
                }
                if($account['cooling']>time()){
                    return resultJson(1,'请勿频繁提交，请等待' . ($account['cooling']-time()) . '秒后再操作');
                }
                Accounts::where('user_id','=',$user_id)->where('type','=','netease')->update(['cooling'=>time()+$reExecute_time]);
                $query->update(['nextExecute'=>time()]);
                return resultJson(1,'申请补挂成功，请稍后查看任务运行情况');
            }
            else{
                return resultJson(0,'非法操作');
            }
            break 1;
            case 'listen':if(config('sys.is_netease_tool')!=1){
                exit;
            }
            $data=Request::post();
            $account=Accounts::where('user_id','=',$data['user_id'] ?? '')->where('uid','=',Session::get('user.uid'))->where('zid','=',WEB_ID)->find();
            if(!$account) return resultJson(0,'非法操作');
            $cookies=CredentialBox::unserializeAccount($account['data']) ?: array();
            if(($data['songid'] ?? '')===''||($data['times'] ?? '')===''){
                return resultJson(0,'参数错误');
            }
            elseif(!is_numeric($data['times'] ?? '')||($data['times'] ?? 0)>1000){
                return resultJson(0,'次数不能超过1000次');
            }
            else{
                $where=[['type','=','0'],['send','=',$cookies['user_id']],['time','>',time()-86400]];
                $count=Captcha::where($where)->count();
                if(!empty(config('sys.netease_tool_limit'))&&$count>=config('sys.netease_tool_limit')){
                    return resultJson(-1,'当前账号今日使用次数过多，请24小时后再试');
                }
                Captcha::add(['type'=>0,'code'=>$data['songid'] ?? '','send'=>$cookies['user_id'],'ip'=>real_ip()]);
                // 所有参数必须 urlencode，防止用户输入注入额外查询参数
                $job = Jobs::where('type', '=', 'netease')->where('user_id', '=', $cookies['user_id'])->where('do', '=', 'listen')->where('uid', '=', Session::get('user.uid'))->where('zid', '=', WEB_ID)->find();
                if (!$job) {
                    Jobs::create(['uid'=>Session::get('user.uid'),'type'=>'netease','user_id'=>$cookies['user_id'],'do'=>'listen','state'=>1,'nextExecute'=>time(),'zid'=>WEB_ID]);
                }
                Jobs::where('type', '=', 'netease')->where('user_id', '=', $cookies['user_id'])->where('do', '=', 'listen')->where('uid', '=', Session::get('user.uid'))->update(['data'=>serialize(['songid'=>$data['songid'],'times'=>(int)$data['times']])]);
                $url = \app\service\CronDispatch::url($cookies['user_id'], 'listen', 'netease');
                if (!$url) return resultJson(0, '无法创建听歌调度，请重试');
                get_curl($url);
                return resultJson(1,'歌曲ID ' . ($data['songid'] ?? '') . ' 成功播放' . ($data['times'] ?? '') . '次');
            }
            break 1;
        }
    }
    /**
     * bilibili 操作
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
    public function bilibili($act=null){
        switch($act){
            case 'geetest_captcha':$do=new BiliHelper();
            $captcha=$do->geetest();
            if(($captcha['code'] ?? 0)==1){
                return resultJson(1,'获取成功',$captcha['data']);
            }
            break 1;
            case 'login':$do=new Bilibili();
            $data=Request::post();
            $login=$do->login($data);
            if(($login['code'] ?? 0)==1){
                preg_match('/DedeUserID=(.*?);/',$login['data']['cookie'],$mid);
                preg_match('/DedeUserID__ckMd5=(.*?);/',$login['data']['cookie'],$mid_md5);
                preg_match('/SESSDATA=(.*?);/',$login['data']['cookie'],$token);
                preg_match('/bili_jct=(.*?);/',$login['data']['cookie'],$csrf);
                $do=new Bilibili($mid[1],$mid_md5[1],$token[1],$csrf[1]);
                $ret=$do->login_info();
                $info=json_decode($ret['body'],true);
                if(empty($info['data']['isLogin'])){
                    return resultJson(0,'Login info failed, please retry');
                }
                $data=['nickname'=>$info['data']['uname'],'avatar'=>$info['data']['face'],'mid'=>$mid[1],'mid_md5'=>$mid_md5[1],'token'=>$token[1],'csrf'=>$csrf[1],'access_key'=>$login['data']['access_key'],];
                if(Accounts::where('user_id','=',$data['mid'] ?? '')->where('uid','<>',Session::get('user.uid'))->find()){
                    return resultJson(-1,'系统已存在该账号，无法继续添加');
                }
                else{
                    $data+=['uid'=>Session::get('user.uid'),'type'=>'bilibili','user_id'=>$data['mid'] ?? ''];
                    try{
                        validate(\app\index\validate\Accounts::class)->scene('add')->check($data);
                    }
                    catch(ValidateException $e){
                        return resultJson(-1,$e->getMessage());
                    }
                    return Accounts::add('bilibili',$data['mid'] ?? '',$data);
                }
            }
            else if(($login['code'] ?? 0)==2){
                return resultJson(2,$login['message'],$login['data']);
            }
            else{
                return resultJson(0,$login['message']);
            }
            break 1;
            case 'verifySendSms':$do=new Bilibili();
            $data=Request::post();
            break 1;
            case 'getQrimg':$do=new Bilibili();
            $qr=new Qrcode();
            $image=$do->getQrimg();
            ob_start();
            $qr->png($image['url'],false,QR_ECLEVEL_L,8,4);
            $image_url=base64_encode(ob_get_contents());
            ob_end_clean();
            return resultJson(1,'获取二维码成功',['oauthKey'=>$image['oauthKey'],'qrimg'=>$image_url]);
            break 1;
            case 'qrLogin':$data=Request::post();
            $do=new Bilibili();
            try{
                $qrlogin=$do->qrLogin($data['oauthKey']);
                if(($qrlogin['code'] ?? 0)==1){
                    preg_match('/DedeUserID=(.*?);/',$qrlogin['data']['cookie'],$mid);
                    preg_match('/DedeUserID__ckMd5=(.*?);/',$qrlogin['data']['cookie'],$mid_md5);
                    preg_match('/SESSDATA=(.*?);/',$qrlogin['data']['cookie'],$token);
                    preg_match('/bili_jct=(.*?);/',$qrlogin['data']['cookie'],$csrf);
                    $do=new Bilibili($mid[1],$mid_md5[1],$token[1],$csrf[1]);
                    $ret=$do->login_info();
                    $info=json_decode($ret['body'],true);
                    if(empty($info['data']['isLogin'])){
                        return resultJson(0,'Login info failed, please retry');
                    }
                    $data=['nickname'=>$info['data']['uname'],'avatar'=>$info['data']['face'],'mid'=>$mid[1],'mid_md5'=>$mid_md5[1],'token'=>$token[1],'csrf'=>$csrf[1],'access_key'=>$qrlogin['data']['access_key'],];
                    if(Accounts::where('user_id','=',$data['mid'] ?? '')->where('uid','<>',Session::get('user.uid'))->find()){
                        return resultJson(-1,'系统已存在该账号，无法继续添加');
                    }
                    else{
                        $data+=['uid'=>Session::get('user.uid'),'type'=>'bilibili','user_id'=>$data['mid'] ?? ''];
                        try{
                            validate(\app\index\validate\Accounts::class)->scene('add')->check($data);
                        }
                        catch(ValidateException $e){
                            return resultJson(-1,$e->getMessage());
                        }
                        return Accounts::add('bilibili',$data['mid'] ?? '',$data);
                    }
                }
                else{
                    return resultJson($qrlogin['code'],$qrlogin['message']);
                }
            }
            catch(\Throwable $e){
                return resultJson(0,'QR login error: ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
            }
            break 1;
            case 'sendSms':$data=Request::post();
            $do=new Bilibili();
            try{
                validate(['phone|手机号'=>'require|mobile'])->check($data);
            }
            catch(ValidateException $e){
                return resultJson(-1,$e->getMessage());
            }
            return json($do->sendSms($data['phone'],'86',$data['validate']??'',$data['token']??'',$data['seccode']??'',$data['challenge']??''));
            break 1;
            case 'smsLogin':$data=Request::post();
            $do=new Bilibili();
            try{
                validate(['captcha_key'=>'require','phone|手机号'=>'require|mobile','code|短信验证码'=>'require|number',])->check($data);
            }
            catch(ValidateException $e){
                return resultJson(-1,$e->getMessage());
            }
            $login=$do->smsLogin($data['captcha_key'] ?? '','86',$data['phone'] ?? '',$data['code'] ?? '');
            if(($login['code'] ?? 0)==1){
                $do=new Bilibili($login['data']['cookie']['mid'],$login['data']['cookie']['mid_md5'],$login['data']['cookie']['token'],$login['data']['cookie']['csrf']);
                $ret=$do->login_info();
                $info=json_decode($ret['body'],true);
                if(empty($info['data']['isLogin'])){
                    return resultJson(0,'Login info failed, please retry');
                }
                $data=['nickname'=>$info['data']['uname'],'avatar'=>$info['data']['face'],'mid'=>$login['data']['cookie']['mid'],'mid_md5'=>$login['data']['cookie']['mid_md5'],'token'=>$login['data']['cookie']['token'],'csrf'=>$login['data']['cookie']['csrf'],'access_key'=>$login['data']['access_key'],];
                if(Accounts::where('user_id','=',$data['mid'] ?? '')->where('uid','<>',Session::get('user.uid'))->find()){
                    return resultJson(-1,'系统已存在该账号，无法继续添加');
                }
                else{
                    $data+=['uid'=>Session::get('user.uid'),'type'=>'bilibili','user_id'=>$data['mid'] ?? ''];
                    try{
                        validate(\app\index\validate\Accounts::class)->scene('add')->check($data);
                    }
                    catch(ValidateException $e){
                        return resultJson(-1,$e->getMessage());
                    }
                    return Accounts::add('bilibili',$data['mid'] ?? '',$data);
                }
            }
            else{
                return resultJson(0,$login['message']);
            }
            case 'delete':$mid=Request::post('mid');
            if(!Accounts::delByUserId($mid)){
                return resultJson(0,'账号不存在或删除失败');
            }
            Jobs::delJob('bilibili',$mid);
            TaskLogs::deleteLogs('bilibili',$mid);
            return resultJson(1,'删除成功');
            break 1;
            case 'set':
            $ownerUserId = Request::post('user_id');
            if (!Accounts::where('user_id', '=', $ownerUserId)->where('uid', '=', Session::get('user.uid'))->where('zid', '=', WEB_ID)->find()) {
                return resultJson(0, '非法操作');
            }
            $act=Request::post('act');
            switch($act){
                case 'zt':$data=Request::post();
                Jobs::refreshJob('netease',$data['user_id'] ?? '');
                if(Tasks::checkTaskPower($data['do'],'bilibili')&&empty(Session::get('user.vip_start'))){
                    return resultJson(-1,'您需要开通VIP会员才可以使用该功能');
                }
                if(Jobs::switchState($data['user_id'] ?? '',$data['do'] ?? '')){
                    return resultJson(1,'修改成功');
                }
                else{
                    return resultJson(0,'修改失败');
                }
                break 1;
                case 'timing':$data=Request::post();
                if(!preg_match('/^\d{1,2}:\d{2}$/', trim($data['timing'] ?? ''))){
                    return resultJson(0,'定时格式不正确，应为 HH:mm');
                }
                if(Jobs::where('type','=','bilibili')->where('user_id','=',$data['user_id'] ?? '')->where('uid','=',Session::get('user.uid'))->whereNotNull('lastExecute')->find()){
                    Accounts::where('type','=','bilibili')->where('user_id','=',$data['user_id'] ?? '')->update(['timing'=>$data['timing'] ?? '']);
                    Jobs::where('type','=','bilibili')->where('user_id','=',$data['user_id'] ?? '')->where('uid','=',Session::get('user.uid'))->update(['nextExecute'=>calc_next_execute($data['timing'] ?? '')]);
                    return resultJson(1,'保存成功');
                }
                else{
                    return resultJson(0,'请先等待系统执行后再设定挂机时间');
                }
                default:$data=Request::post();
                $config=serialize(json_decode($data['config'] ?? '', true) ?: []);
                if(Jobs::where('type','=','bilibili')->where('user_id','=',$data['user_id'] ?? '')->where('uid','=',Session::get('user.uid'))->where('do','=',$data['do'] ?? '')->update(['data'=>$config])!==false){
                    return resultJson(1,'保存成功');
                }
                else{
                    return resultJson(0,'保存失败');
                }
                break 1;
            }
            break 1;
            case 'logs':$mid=Request::param('user_id');
            return json(TaskLogs::searchLogs('bilibili',$mid) ?: array());
            break 1;
            case 'reExecute':$user_id=Request::post('user_id');
            $account=Accounts::where('user_id','=',$user_id)->find();
            if(empty(config('sys.reExecute_time'))||config('sys.reExecute_time')==null){
                $reExecute_time=300;
            }
            else{
                $reExecute_time=config('sys.reExecute_time');
            }
            if($account && Session::get('user.uid')==$account['uid']){
                $query=Jobs::where('user_id','=',$user_id)->where('type','=','bilibili')->where('uid','=',Session::get('user.uid'))->where('state','=',1);
                if(count($query->select())==0){
                    return resultJson(1,'没有需要补挂的任务');
                }
                if($account['cooling']>time()){
                    return resultJson(1,'请勿频繁提交，请等待' . ($account['cooling']-time()) . '秒后再操作');
                }
                Accounts::where('user_id','=',$user_id)->where('type','=','bilibili')->update(['cooling'=>time()+$reExecute_time]);
                $query->update(['nextExecute'=>time()]);
                return resultJson(1,'申请补挂成功，请稍后查看任务运行情况');
            }
            else{
                return resultJson(0,'非法操作');
            }
            break 1;
        }
    }
    /**
     * sport 操作
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
    public function sport($act=null){
        switch($act){
            case 'add':$do=new Step();
            $data=Request::post();
            if(Tasks::checkTaskPower('step')&&empty(Session::get('user.vip_start'))){
                return resultJson(-1,'您需要开通VIP会员才可以使用该功能');
            }
            else{
                // login() 已返回解码后的数组（内部只取响应体），无需再解一层
                $login=$do->login($data['username'] ?? '',$data['password'] ?? '');
                $arr=$login;
                if(is_array($arr) && ($arr['result'] ?? '')=='ok'){
                    $data=['user_id'=>$arr['token_info']['user_id'],'username'=>$data['username'] ?? '','password'=>$data['password'] ?? '','nickname'=>$arr['thirdparty_info']['nickname'],'login_token'=>$arr['token_info']['login_token'],'app_token'=>$arr['token_info']['app_token']];
                    if(Accounts::where('user_id','=',$data['user_id'] ?? '')->where('uid','<>',Session::get('user.uid'))->find()){
                        return resultJson(-1,'系统已存在该账号，无法继续添加');
                    }
                    else{
                        $data+=['uid'=>Session::get('user.uid'),'type'=>'sport','user_id'=>$data['user_id'] ?? ''];
                        try{
                            validate(\app\index\validate\Accounts::class)->scene('add')->check($data);
                        }
                        catch(ValidateException $e){
                            return resultJson(-1,$e->getMessage());
                        }
                        return Accounts::add('sport',$data['user_id'] ?? '',$data);
                    }
                }
                else{
                    return resultJson(0,'登录失败，请检查账号密码是否正确');
                }
            }
            break 1;
            case 'delete':$user_id=Request::post('user_id');
            if(!Accounts::delByUserId($user_id)){
                return resultJson(0,'账号不存在或删除失败');
            }
            Jobs::delJob('sport',$user_id);
            TaskLogs::deleteLogs('sport',$user_id);
            return resultJson(1,'删除成功');
            break 1;
            case 'set':
            $ownerUserId = Request::post('user_id');
            if (!Accounts::where('user_id', '=', $ownerUserId)->where('uid', '=', Session::get('user.uid'))->where('zid', '=', WEB_ID)->find()) {
                return resultJson(0, '非法操作');
            }
            $act=Request::post('act');
            switch($act){
                case 'zt':$data=Request::post();
                Jobs::refreshJob('netease',$data['user_id'] ?? '');
                if(Tasks::checkTaskPower($data['do'],'sport')&&empty(Session::get('user.vip_start'))){
                    return resultJson(-1,'您需要开通VIP会员才可以使用该功能');
                }
                if(Jobs::switchState($data['user_id'] ?? '',$data['do'] ?? '')){
                    return resultJson(1,'修改成功');
                }
                else{
                    return resultJson(0,'修改失败');
                }
                break 1;
                case 'timing':$data=Request::post();
                if(!preg_match('/^\d{1,2}:\d{2}$/', trim($data['timing'] ?? ''))){
                    return resultJson(0,'定时格式不正确，应为 HH:mm');
                }
                if(Jobs::where('type','=','sport')->where('user_id','=',$data['user_id'] ?? '')->where('uid','=',Session::get('user.uid'))->whereNotNull('lastExecute')->find()){
                    Accounts::where('type','=','sport')->where('user_id','=',$data['user_id'] ?? '')->update(['timing'=>$data['timing'] ?? '']);
                    Jobs::where('type','=','sport')->where('user_id','=',$data['user_id'] ?? '')->where('uid','=',Session::get('user.uid'))->update(['nextExecute'=>calc_next_execute($data['timing'] ?? '')]);
                    return resultJson(1,'保存成功');
                }
                else{
                    return resultJson(0,'请先等待系统执行后再设定挂机时间');
                }
                default:$data=Request::post();
                try{
                    validate(Sport::class)->check($data);
                }
                catch(ValidateException $e){
                    return resultJson(-1,$e->getMessage());
                }
                $config=serialize(json_decode($data['config'] ?? '', true) ?: []);
                if(Jobs::where('type','=','sport')->where('user_id','=',$data['user_id'] ?? '')->where('uid','=',Session::get('user.uid'))->where('do','=',$data['do'] ?? '')->update(['data'=>$config])!==false){
                    return resultJson(1,'保存成功');
                }
                else{
                    return resultJson(0,'保存失败');
                }
                break 1;
            }
            break 1;
            case 'logs':$user_id=Request::param('user_id');
            return json(TaskLogs::searchLogs('sport',$user_id) ?: array());
            break 1;
            case 'reExecute':$user_id=Request::post('user_id');
            $account=Accounts::where('user_id','=',$user_id)->find();
            if(empty(config('sys.reExecute_time'))||config('sys.reExecute_time')==null){
                $reExecute_time=300;
            }
            else{
                $reExecute_time=config('sys.reExecute_time');
            }
            if($account && Session::get('user.uid')==$account['uid']){
                $query=Jobs::where('user_id','=',$user_id)->where('type','=','sport')->where('uid','=',Session::get('user.uid'))->where('state','=',1);
                if(count($query->select())==0){
                    return resultJson(1,'没有需要补挂的任务');
                }
                if($account['cooling']>time()){
                    return resultJson(1,'请勿频繁提交，请等待' . ($account['cooling']-time()) . '秒后再操作');
                }
                Accounts::where('user_id','=',$user_id)->where('type','=','sport')->update(['cooling'=>time()+$reExecute_time]);
                $query->update(['nextExecute'=>time()]);
                return resultJson(1,'申请补挂成功，请稍后查看任务运行情况');
            }
            else{
                return resultJson(0,'非法操作');
            }
            break 1;
        }
    }
    /**
     * iqiyi 操作
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
    public function iqiyi($act=null){
        switch($act){
            case 'getQrimg':$do=new Iqiyi();
            $qr=new Qrcode();
            $token_info=$do->getLoginToken();
            ob_start();
            $qr->png($token_info['data']['url'],false,QR_ECLEVEL_L,8,4);
            $image_url=base64_encode(ob_get_contents());
            ob_end_clean();
            return resultJson(1,'获取二维码成功',['token'=>$token_info['data']['token'],'qrimg'=>$image_url]);
            break 1;
            case 'qrLogin':$do=new Iqiyi();
            $data=Request::post();
            $qrlogin=$do->qrLogin($data['token'] ?? '');
            if(($qrlogin['code'] ?? 0)==200){
                if(Accounts::where('user_id','=',$qrlogin['data']['uid'])->where('uid','<>',Session::get('user.uid'))->find()){
                    return resultJson(-1,'系统已存在该账号，无法继续添加');
                }
                else{
                    $data+=['uid'=>Session::get('user.uid'),'type'=>'iqiyi','user_id'=>$qrlogin['data']['uid']];
                    try{
                        validate(\app\index\validate\Accounts::class)->scene('add')->check($data);
                    }
                    catch(ValidateException $e){
                        return resultJson(-1,$e->getMessage());
                    }
                    return Accounts::add('iqiyi',$qrlogin['data']['uid'],$qrlogin['data']);
                }
            }
            else{
                return resultJson($qrlogin['code'],$qrlogin['message']);
            }
            break 1;
            case 'delete':$user_id=Request::post('user_id');
            if(!Accounts::delByUserId($user_id)){
                return resultJson(0,'账号不存在或删除失败');
            }
            Jobs::delJob('iqiyi',$user_id);
            TaskLogs::deleteLogs('iqiyi',$user_id);
            return resultJson(1,'删除成功');
            break 1;
            case 'set':
            $ownerUserId = Request::post('user_id');
            if (!Accounts::where('user_id', '=', $ownerUserId)->where('uid', '=', Session::get('user.uid'))->where('zid', '=', WEB_ID)->find()) {
                return resultJson(0, '非法操作');
            }
            $act=Request::post('act');
            switch($act){
                case 'zt':$data=Request::post();
                Jobs::refreshJob('iqiyi',$data['user_id'] ?? '');
                if(Tasks::checkTaskPower($data['do'],'iqiyi')&&empty(Session::get('user.vip_start'))){
                    return resultJson(-1,'您需要开通VIP会员才可以使用该功能');
                }
                if(Jobs::switchState($data['user_id'] ?? '',$data['do'] ?? '')){
                    return resultJson(1,'修改成功');
                }
                else{
                    return resultJson(0,'修改失败');
                }
                break 1;
                case 'timing':$data=Request::post();
                if(!preg_match('/^\d{1,2}:\d{2}$/', trim($data['timing'] ?? ''))){
                    return resultJson(0,'定时格式不正确，应为 HH:mm');
                }
                if(Jobs::where('type','=','iqiyi')->where('user_id','=',$data['user_id'] ?? '')->where('uid','=',Session::get('user.uid'))->whereNotNull('lastExecute')->find()){
                    Accounts::where('type','=','iqiyi')->where('user_id','=',$data['user_id'] ?? '')->update(['timing'=>$data['timing'] ?? '']);
                    Jobs::where('type','=','iqiyi')->where('user_id','=',$data['user_id'] ?? '')->where('uid','=',Session::get('user.uid'))->update(['nextExecute'=>calc_next_execute($data['timing'] ?? '')]);
                    return resultJson(1,'保存成功');
                }
                else{
                    return resultJson(0,'请先等待系统执行后再设定挂机时间');
                }
                default:$data=Request::post();
                $config=serialize(json_decode($data['config'] ?? '', true) ?: []);
                if(Jobs::where('type','=','iqiyi')->where('user_id','=',$data['user_id'] ?? '')->where('uid','=',Session::get('user.uid'))->where('do','=',$data['do'] ?? '')->update(['data'=>$config])!==false){
                    return resultJson(1,'保存成功');
                }
                else{
                    return resultJson(0,'保存失败');
                }
                break 1;
            }
            break 1;
            case 'logs':$user_id=Request::param('user_id');
            return json(TaskLogs::searchLogs('iqiyi',$user_id) ?: array());
            break 1;
            case 'reExecute':$user_id=Request::post('user_id');
            $account=Accounts::where('user_id','=',$user_id)->find();
            if(empty(config('sys.reExecute_time'))||config('sys.reExecute_time')==null){
                $reExecute_time=300;
            }
            else{
                $reExecute_time=config('sys.reExecute_time');
            }
            if($account && Session::get('user.uid')==$account['uid']){
                $query=Jobs::where('user_id','=',$user_id)->where('type','=','iqiyi')->where('uid','=',Session::get('user.uid'))->where('state','=',1);
                if(count($query->select())==0){
                    return resultJson(1,'没有需要补挂的任务');
                }
                if($account['cooling']>time()){
                    return resultJson(1,'请勿频繁提交，请等待' . ($account['cooling']-time()) . '秒后再操作');
                }
                Accounts::where('user_id','=',$user_id)->where('type','=','iqiyi')->update(['cooling'=>time()+$reExecute_time]);
                $query->update(['nextExecute'=>time()]);
                return resultJson(1,'申请补挂成功，请稍后查看任务运行情况');
            }
            else{
                return resultJson(0,'非法操作');
            }
            break 1;
        }
    }
    /**
     * qq 操作
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
    public function qq($act=null){
        switch($act){
            case 'add':$data=Request::post();
            $do=new QHelper();
            Users::updateMyInfo();
            if(($data['account'] ?? '')!==''&&($data['password'] ?? '')!==''){
                $where=[['type','=',2],['ip','=',real_ip()],['time','>',time()-86400]];
                $count=Captcha::where($where)->count();
                if(!empty(config('sys.login_system_iplimit'))&&$count>=config('sys.login_system_iplimit')){
                    return resultJson(-1,'今日尝试登录次数过多，请24小时后再试');
                }
                $login=$do->qqlogin($data['account'] ?? '',$data['password'] ?? '',$data['area'] ?? '',$data['sms_code'] ?? '');
                if(($login['code'] ?? 0)==200){
                    unset($data['account']);
                    unset($data['sms_code']);
                    $data=array_merge($login['data'],$data);
                    if(Accounts::where('user_id','=',$data['uin'] ?? '')->where('uid','<>',Session::get('user.uid'))->find()){
                        return resultJson(-1,'系统已存在该账号，无法继续添加');
                    }
                    else{
                        $data+=['type'=>'qq','uid'=>Session::get('user.uid'),'user_id'=>$data['uin'] ?? '',];
                        try{
                            validate(\app\index\validate\Accounts::class)->scene('add')->check($data);
                        }
                        catch(ValidateException $e){
                            return resultJson(-1,$e->getMessage());
                        }
                        return Accounts::add('qq',$data['uin'] ?? '',$data);
                    }
                }
                else{
                    $captcha=['type'=>2,'code'=>'code','send'=>Session::get('user.uid'),'ip'=>real_ip()];
                    Captcha::add($captcha);
                    return resultJson($login['code'],$login['message'],$login['code']==207?$login['data']:null);
                }
            }
            else{
                return resultJson(0,'参数错误');
            }
            break 1;
            case 'smscode':$data=Request::post();
            $do=new QHelper();
            if(($data['account'] ?? '')!==''&&($data['password'] ?? '')!==''){
                $login=$do->send_sms_code($data['account'] ?? '',$data['password'] ?? '',$data['area'] ?? '');
                if(($login['code'] ?? 0)==200){
                    return resultJson(1,'验证码发送成功，请输入验证码完成登录');
                }
                else{
                    return resultJson($login['code'],$login['message']);
                }
            }
            else{
                return resultJson(0,'参数错误');
            }
            break 1;
            case 'dovc':$data=Request::post();
            $do=new QHelper();
            if(($data['account'] ?? '')!==''&&($data['password'] ?? '')!==''&&($data['ticket'] ?? '')!==''){
                $login=$do->dovc($data['account'] ?? '',$data['password'] ?? '',$data['area'] ?? '',$data['ticket'] ?? '');
                if(($login['code'] ?? 0)==200){
                    unset($data['account']);
                    $data=array_merge($login['data'],$data);
                    if(Accounts::where('user_id','=',$data['uin'] ?? '')->where('uid','<>',Session::get('user.uid'))->find()){
                        return resultJson(-1,'系统已存在该账号，无法继续添加');
                    }
                    else{
                        $data+=['type'=>'qq','uid'=>Session::get('user.uid'),'user_id'=>$data['uin'] ?? '',];
                        try{
                            validate(\app\index\validate\Accounts::class)->scene('add')->check($data);
                        }
                        catch(ValidateException $e){
                            return resultJson(-1,$e->getMessage());
                        }
                        return Accounts::add('qq',$data['uin'] ?? '',$data);
                    }
                }
                return resultJson($login['code'],$login['message'],$login['data']);
            }
            else{
                return resultJson(0,'参数错误');
            }
            break 1;
            case 'getQrimg':$data=Request::post();
            $do=new QHelper();
            $qr=$do->getqrpic($data['account'] ?? '', $data['area'] ?? '86');
            if(($qr['code'] ?? 0) != 200 || empty($qr['data']['qrimg'])){
                return resultJson(0,$qr['message'] ?? '获取二维码失败');
            }
            return resultJson(1,'获取二维码成功',['qrimg'=>$qr['data']['qrimg']]);
            break 1;
            case 'qrLogin':$data=Request::post();
            $do=new QHelper();
            $qrlogin=$do->qrlogin($data['account'] ?? '',$data['area'] ?? '');
            if(($qrlogin['code'] ?? 0)==200){
                $data=array_merge($qrlogin['data']);
                if(Accounts::where('user_id','=',$data['uin'] ?? '')->where('uid','<>',Session::get('user.uid'))->find()){
                    return resultJson(-1,'系统已存在该账号，无法继续添加');
                }
                else{
                    $data+=['type'=>'qq','uid'=>Session::get('user.uid'),'user_id'=>$data['uin'] ?? '',];
                    try{
                        validate(\app\index\validate\Accounts::class)->scene('add')->check($data);
                    }
                    catch(ValidateException $e){
                        return resultJson(-1,$e->getMessage());
                    }
                    return Accounts::add('qq',$data['uin'] ?? '',$data);
                }
            }
            else{
                return resultJson($qrlogin['code'],$qrlogin['message']);
            }
            break 1;
            case 'get_qrlogin':$image=trim($_POST['image']);
            // 二维码识别云端 API（自建服务后配置 sys.qq_qrcode_api）
        $qrcodeApi = config('sys.qq_qrcode_api') ?: '';
        $data=get_curl($qrcodeApi,'image=' . urlencode($image));
            $arr=json_decode($data,true);
            return resultJson(1,'获取链接成功',['url'=>$arr['url']]);
            break 1;
            case 'delete':$user_id=Request::post('user_id');
            if(!Accounts::delByUserId($user_id)){
                return resultJson(0,'账号不存在或删除失败');
            }
            Jobs::delJob('qq',$user_id);
            TaskLogs::deleteLogs('qq',$user_id);
            return resultJson(1,'删除成功');
            break 1;
            case 'set':
            $ownerUserId = Request::post('user_id');
            if (!Accounts::where('user_id', '=', $ownerUserId)->where('uid', '=', Session::get('user.uid'))->where('zid', '=', WEB_ID)->find()) {
                return resultJson(0, '非法操作');
            }
            $act=Request::post('act');
            switch($act){
                case 'zt':$data=Request::post();
                Jobs::refreshJob('qq',$data['user_id'] ?? '');
                if(Tasks::checkTaskPower($data['do'],'qq')&&empty(Session::get('user.vip_start'))){
                    return resultJson(-1,'您需要开通VIP会员才可以使用该功能');
                }
                if(Jobs::switchState($data['user_id'] ?? '',$data['do'] ?? '')){
                    return resultJson(1,'修改成功');
                }
                else{
                    return resultJson(0,'修改失败');
                }
                break 1;
                default:$data=Request::post();
                $config=serialize(json_decode($data['config'] ?? '', true) ?: []);
                if(Jobs::where('type','=','qq')->where('user_id','=',$data['user_id'] ?? '')->where('uid','=',Session::get('user.uid'))->where('do','=',$data['do'] ?? '')->update(['data'=>$config])!==false){
                    return resultJson(1,'保存成功');
                }
                else{
                    return resultJson(0,'保存失败');
                }
                break 1;
            }
            break 1;
            case 'logs':$user_id=Request::param('user_id');
            return json(TaskLogs::searchLogs('qq',$user_id) ?: array());
            break 1;
            case 'reExecute':$user_id=Request::post('user_id');
            $account=Accounts::where('user_id','=',$user_id)->find();
            if(empty(config('sys.reExecute_time'))||config('sys.reExecute_time')==null){
                $reExecute_time=300;
            }
            else{
                $reExecute_time=config('sys.reExecute_time');
            }
            if($account && Session::get('user.uid')==$account['uid']){
                $query=Jobs::where('user_id','=',$user_id)->where('type','=','qq')->where('uid','=',Session::get('user.uid'))->where('state','=',1);
                if(count($query->select())==0){
                    return resultJson(1,'没有需要补挂的任务');
                }
                if($account['cooling']>time()){
                    return resultJson(1,'请勿频繁提交，请等待' . ($account['cooling']-time()) . '秒后再操作');
                }
                Accounts::where('user_id','=',$user_id)->where('type','=','qq')->update(['cooling'=>time()+$reExecute_time]);
                $query->update(['nextExecute'=>time()]);
                return resultJson(1,'申请补挂成功，请稍后查看任务运行情况');
            }
            else{
                return resultJson(0,'非法操作');
            }
            break 1;
        }
    }
    /**
     * tieba 操作
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
    public function tieba($act=null){
        switch($act){
            case 'getQrimg':$do=new TiebaHelper();
            $qr=new Qrcode();
            $qr_info=$do->getQrcode();
            ob_start();
            $qr->png($qr_info['data']['link'],false,QR_ECLEVEL_L,8,4);
            $image_url=base64_encode(ob_get_contents());
            ob_end_clean();
            return resultJson(1,'获取二维码成功',['sign'=>$qr_info['data']['sign'],'qrimg'=>$image_url]);
            break 1;
            case 'qrLogin':$do=new TiebaHelper();
            $data=Request::post();
            $qrlogin=$do->qrLogin($data['sign'] ?? '');
            if(($qrlogin['code'] ?? 0)==0){
                if(Accounts::where('user_id','=',$qrlogin['data']['uid'])->where('uid','<>',Session::get('user.uid'))->find()){
                    return resultJson(-1,'系统已存在该账号，无法继续添加');
                }
                else{
                    $data+=['uid'=>Session::get('user.uid'),'type'=>'tieba','user_id'=>$qrlogin['data']['uid']];
                    try{
                        validate(\app\index\validate\Accounts::class)->scene('add')->check($data);
                    }
                    catch(ValidateException $e){
                        return resultJson(-1,$e->getMessage());
                    }
                    return Accounts::add('tieba',$qrlogin['data']['uid'],$qrlogin['data']);
                }
            }
            else{
                return resultJson($qrlogin['code'],$qrlogin['message']);
            }
            break 1;
            case 'delete':$user_id=Request::post('user_id');
            if(!Accounts::delByUserId($user_id)){
                return resultJson(0,'账号不存在或删除失败');
            }
            Jobs::delJob('tieba',$user_id);
            TaskLogs::deleteLogs('tieba',$user_id);
            return resultJson(1,'删除成功');
            break 1;
            case 'set':
            $ownerUserId = Request::post('user_id');
            if (!Accounts::where('user_id', '=', $ownerUserId)->where('uid', '=', Session::get('user.uid'))->where('zid', '=', WEB_ID)->find()) {
                return resultJson(0, '非法操作');
            }
            $act=Request::post('act');
            switch($act){
                case 'zt':$data=Request::post();
                Jobs::refreshJob('tieba',$data['user_id'] ?? '');
                if(Tasks::checkTaskPower($data['do'],'tieba')&&empty(Session::get('user.vip_start'))){
                    return resultJson(-1,'您需要开通VIP会员才可以使用该功能');
                }
                if(Jobs::switchState($data['user_id'] ?? '',$data['do'] ?? '')){
                    return resultJson(1,'修改成功');
                }
                else{
                    return resultJson(0,'修改失败');
                }
                break 1;
                case 'timing':$data=Request::post();
                if(Jobs::where('type','=','tieba')->where('user_id','=',$data['user_id'] ?? '')->where('uid','=',Session::get('user.uid'))->whereNotNull('lastExecute')->find()){
                    if(!preg_match('/^\d{1,2}:\d{2}$/', trim($data['timing'] ?? ''))){
                        return resultJson(0,'定时格式不正确，应为 HH:mm');
                    }
                    Accounts::where('type','=','tieba')->where('user_id','=',$data['user_id'] ?? '')->update(['timing'=>$data['timing'] ?? '']);
                    Jobs::where('type','=','tieba')->where('user_id','=',$data['user_id'] ?? '')->where('uid','=',Session::get('user.uid'))->update(['nextExecute'=>calc_next_execute($data['timing'] ?? '')]);
                    return resultJson(1,'保存成功');
                }
                else{
                    return resultJson(0,'请先等待系统执行后再设定挂机时间');
                }
                default:$data=Request::post();
                $config=serialize(json_decode($data['config'] ?? '', true) ?: []);
                if(Jobs::where('type','=','tieba')->where('user_id','=',$data['user_id'] ?? '')->where('uid','=',Session::get('user.uid'))->where('do','=',$data['do'] ?? '')->update(['data'=>$config])!==false){
                    return resultJson(1,'保存成功');
                }
                else{
                    return resultJson(0,'保存失败');
                }
                break 1;
            }
            break 1;
            case 'logs':$user_id=Request::param('user_id');
            return json(TaskLogs::searchLogs('tieba',$user_id) ?: array());
            break 1;
            case 'reExecute':$user_id=Request::post('user_id');
            $account=Accounts::where('user_id','=',$user_id)->find();
            if(empty(config('sys.reExecute_time'))||config('sys.reExecute_time')==null){
                $reExecute_time=300;
            }
            else{
                $reExecute_time=config('sys.reExecute_time');
            }
            if($account && Session::get('user.uid')==$account['uid']){
                $query=Jobs::where('user_id','=',$user_id)->where('type','=','tieba')->where('uid','=',Session::get('user.uid'))->where('state','=',1);
                if(count($query->select())==0){
                    return resultJson(1,'没有需要补挂的任务');
                }
                if($account['cooling']>time()){
                    return resultJson(1,'请勿频繁提交，请等待' . ($account['cooling']-time()) . '秒后再操作');
                }
                Accounts::where('user_id','=',$user_id)->where('type','=','tieba')->update(['cooling'=>time()+$reExecute_time]);
                $query->update(['nextExecute'=>time()]);
                return resultJson(1,'申请补挂成功，请稍后查看任务运行情况');
            }
            else{
                return resultJson(0,'非法操作');
            }
            break 1;
        }
    }
    /**
     * mihoyo 操作
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
    public function mihoyo($act=null){
        switch($act){
            case 'getGeetest':$do=new Mihoyo();
            $captcha=$do->getGeetest();
            if(($captcha['code'] ?? 0)==200){
                return resultJson(1,'获取极验成功',$captcha['data']);
            }
            else{
                return resultJson(0,'获取极验失败');
            }
            break 1;
            case 'add':$do=new Mihoyo();
            $data=Request::post();
            $login=$do->first_login($data);
            if(($login['code'] ?? 0)==200){
                if(Accounts::where('user_id','=',$login['data']['ltuid'])->where('uid','<>',Session::get('user.uid'))->find()){
                    return resultJson(-1,'系统已存在该账号，无法继续添加');
                }
                else{
                    try{
                        validate(\app\index\validate\Accounts::class)->scene('add')->check(['uid'=>Session::get('user.uid'),'type'=>'mihoyo','user_id'=>$login['data']['ltuid']]);
                    }
                    catch(ValidateException $e){
                        return resultJson(-1,$e->getMessage());
                    }
                    Accounts::add('mihoyo',$login['data']['ltuid'],$login['data']);
                    return resultJson(1,'一次登录成功');
                }
            }
            else{
                return resultJson($login['code'],$login['message']);
            }
            break 1;
            case 'add2':$do=new Mihoyo();
            $data=Request::post();
            $login=$do->second_login($data);
            if(($login['code'] ?? 0)==200){
                $account=Accounts::where('user_id','=',$login['data']['login_uid'])->where('uid','=',Session::get('user.uid'))->find();
                $account_info = ($account && !empty($account['data'])) ? (CredentialBox::unserializeAccount($account['data']) ?: array()) : array();
                $new_account_info=array_merge($account_info,$login['data']);
                Accounts::where('user_id','=',$login['data']['login_uid'])->where('uid','=',Session::get('user.uid'))->update(['data'=>serialize(CredentialBox::encryptFields($new_account_info))]);
                return resultJson(1,'登录成功');
            }
            else{
                return resultJson($login['code'],$login['message']);
            }
            break 1;
            case 'delete':$user_id=Request::post('user_id');
            if(!Accounts::delByUserId($user_id)){
                return resultJson(0,'账号不存在或删除失败');
            }
            Jobs::delJob('mihoyo',$user_id);
            TaskLogs::deleteLogs('mihoyo',$user_id);
            return resultJson(1,'删除成功');
            break 1;
            case 'set':
            $ownerUserId = Request::post('user_id');
            if (!Accounts::where('user_id', '=', $ownerUserId)->where('uid', '=', Session::get('user.uid'))->where('zid', '=', WEB_ID)->find()) {
                return resultJson(0, '非法操作');
            }
            $act=Request::post('act');
            switch($act){
                case 'zt':$data=Request::post();
                Jobs::refreshJob('mihoyo',$data['user_id'] ?? '');
                if(Tasks::checkTaskPower($data['do'],'mihoyo')&&empty(Session::get('user.vip_start'))){
                    return resultJson(-1,'您需要开通VIP会员才可以使用该功能');
                }
                if(Jobs::switchState($data['user_id'] ?? '',$data['do'] ?? '')){
                    return resultJson(1,'修改成功');
                }
                else{
                    return resultJson(0,'修改失败');
                }
                break 1;
                case 'timing':$data=Request::post();
                if(!preg_match('/^\d{1,2}:\d{2}$/', trim($data['timing'] ?? ''))){
                    return resultJson(0,'定时格式不正确，应为 HH:mm');
                }
                if(Jobs::where('type','=','mihoyo')->where('user_id','=',$data['user_id'] ?? '')->where('uid','=',Session::get('user.uid'))->whereNotNull('lastExecute')->find()){
                    Accounts::where('type','=','mihoyo')->where('user_id','=',$data['user_id'] ?? '')->update(['timing'=>$data['timing'] ?? '']);
                    Jobs::where('type','=','mihoyo')->where('user_id','=',$data['user_id'] ?? '')->where('uid','=',Session::get('user.uid'))->update(['nextExecute'=>calc_next_execute($data['timing'] ?? '')]);
                    return resultJson(1,'保存成功');
                }
                else{
                    return resultJson(0,'请先等待系统执行后再设定挂机时间');
                }
                default:$data=Request::post();
                $config=serialize(json_decode($data['config'] ?? '', true) ?: []);
                if(Jobs::where('type','=','mihoyo')->where('user_id','=',$data['user_id'] ?? '')->where('uid','=',Session::get('user.uid'))->where('do','=',$data['do'] ?? '')->update(['data'=>$config])!==false){
                    return resultJson(1,'保存成功');
                }
                else{
                    return resultJson(0,'保存失败');
                }
                break 1;
            }
            break 1;
            case 'logs':$user_id=Request::param('user_id');
            return json(TaskLogs::searchLogs('mihoyo',$user_id) ?: array());
            break 1;
            case 'reExecute':$user_id=Request::post('user_id');
            $account=Accounts::where('user_id','=',$user_id)->find();
            if(empty(config('sys.reExecute_time'))||config('sys.reExecute_time')==null){
                $reExecute_time=300;
            }
            else{
                $reExecute_time=config('sys.reExecute_time');
            }
            if($account && Session::get('user.uid')==$account['uid']){
                $query=Jobs::where('user_id','=',$user_id)->where('type','=','mihoyo')->where('uid','=',Session::get('user.uid'))->where('state','=',1);
                if(count($query->select())==0){
                    return resultJson(1,'没有需要补挂的任务');
                }
                if($account['cooling']>time()){
                    return resultJson(1,'请勿频繁提交，请等待' . ($account['cooling']-time()) . '秒后再操作');
                }
                Accounts::where('user_id','=',$user_id)->where('type','=','mihoyo')->update(['cooling'=>time()+$reExecute_time]);
                $query->update(['nextExecute'=>time()]);
                return resultJson(1,'申请补挂成功，请稍后查看任务运行情况');
            }
            else{
                return resultJson(0,'非法操作');
            }
            break 1;
        }
    }
    /**
     * epic 操作
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
    public function epic($act=null){
        switch($act){
            case 'setEmail':$data=Request::post();
            if(empty(Session::get('user.vip_start'))){
                return resultJson(-1,'您需要开通VIP会员才可以使用该功能');
            }
            try{
                validate(['email|邮箱'=>'require|email','timing|通知时间'=>'require',])->check($data);
            }
            catch(ValidateException $e){
                return resultJson(-1,$e->getMessage());
            }
            $job=Jobs::where('uid','=',Session::get('user.uid'))->where('type','=','epic')->where('do','=','weeklyGameNotify')->find();
            if($job){
                $job->user_id=Session::get('user.uid');
                $job->data=serialize(['timing'=>$data['timing'] ?? '', 'email'=>$data['email'] ?? '']);
                $job->nextExecute=time();
                $job->save();
            }
            else{
                Jobs::create(['uid'=>Session::get('user.uid'),'type'=>'epic','user_id'=>$data['email'] ?? '','do'=>'weeklyGameNotify','data'=>serialize(['timing'=>$data['timing'] ?? '']),'state'=>1,'nextExecute'=>time(),]);
            }
            return resultJson(1,'修改成功');
            break 1;
            case 'funcSwitch':if(empty(Session::get('user.vip_start'))){
                return resultJson(-1,'您需要开通VIP会员才可以使用该功能');
            }
            $job=Jobs::where('uid','=',Session::get('user.uid'))->where('type','=','epic')->where('do','=','weeklyGameNotify')->find();
            if(!$job){
                return resultJson(0,'请先设置通知邮箱或通知时间');
            }
            $jobData=CredentialBox::unserializeAccount($job['data']);
            $timing=is_array($jobData) ? ($jobData['timing'] ?? '') : '';
            if(empty($job['user_id'])||empty($timing)){
                return resultJson(0,'请先设置通知邮箱或通知时间');
            }
            // 显式切换状态（位运算在字符串状态下结果异常）
            $job->state = $job['state'] == 1 ? 0 : 1;
            $job->save();
            return resultJson(1,'修改成功');
            break 1;
        }
    }
    /**
     * heybox 操作
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
    public function heybox($act=null){
        switch($act){
            case 'add':$data=Request::post();
            $do=new BlackBox();
            if(($data['username'] ?? '')!==''&&($data['password'] ?? '')!==''){
                $login=$do->login($data['username'] ?? '',$data['password'] ?? '');
                if(($login['code'] ?? 0)==200){
                    $data=array_merge($login['data']);
                    if(Accounts::where('user_id','=',$data['user_id'] ?? '')->where('uid','<>',Session::get('user.uid'))->find()){
                        return resultJson(-1,'系统已存在该账号，无法继续添加');
                    }
                    else{
                        $data+=['uid'=>Session::get('user.uid'),'type'=>'heybox','user_id'=>$data['user_id'] ?? ''];
                        try{
                            validate(\app\index\validate\Accounts::class)->scene('add')->check($data);
                        }
                        catch(ValidateException $e){
                            return resultJson(-1,$e->getMessage());
                        }
                        return Accounts::add('heybox',$data['user_id'] ?? '',$data);
                    }
                }
                else{
                    return resultJson(0,$login['message']);
                }
            }
            else{
                return resultJson(0,'参数错误');
            }
            break 1;
            case 'getQrimg':$do=new \xiaoheihe\XhhQr();
            $qr=new Qrcode();
            $image=$do->getQrimg();
            if($image['code']!=1){
                return resultJson(0,$image['message']);
            }
            ob_start();
            $qr->png($image['url'],false,QR_ECLEVEL_L,8,4);
            $image_url=base64_encode(ob_get_contents());
            ob_end_clean();
            return resultJson(1,'获取二维码成功',['token'=>$image['token'],'qrimg'=>$image_url]);
            break 1;
            case 'qrLogin':$data=Request::post();
            $do=new \xiaoheihe\XhhQr();
            $qrlogin=$do->qrLogin($data['token'] ?? '');
            if(($qrlogin['code'] ?? 0)==1){
                $ldata=$qrlogin['data'];
                if(Accounts::where('user_id','=',$ldata['user_id'])->where('uid','<>',Session::get('user.uid'))->find()){
                    return resultJson(-1,'系统已存在该账号，无法继续添加');
                }
                $ldata+=['uid'=>Session::get('user.uid'),'type'=>'heybox','user_id'=>$ldata['user_id']];
                try{
                    validate(\app\index\validate\Accounts::class)->scene('add')->check($ldata);
                }
                catch(ValidateException $e){
                    return resultJson(-1,$e->getMessage());
                }
                return Accounts::add('heybox',$ldata['user_id'],$ldata);
            }
            elseif(($qrlogin['code'] ?? 0)==800){
                return resultJson(800,$qrlogin['message']);
            }
            else{
                return resultJson(0,$qrlogin['message']);
            }
            break 1;
            case 'delete':$user_id=Request::post('user_id');
            if(!Accounts::delByUserId($user_id)){
                return resultJson(0,'账号不存在或删除失败');
            }
            Jobs::delJob('heybox',$user_id);
            TaskLogs::deleteLogs('heybox',$user_id);
            return resultJson(1,'删除成功');
            break 1;
            case 'set':
            $ownerUserId = Request::post('user_id');
            if (!Accounts::where('user_id', '=', $ownerUserId)->where('uid', '=', Session::get('user.uid'))->where('zid', '=', WEB_ID)->find()) {
                return resultJson(0, '非法操作');
            }
            $act=Request::post('act');
            switch($act){
                case 'zt':$data=Request::post();
                Jobs::refreshJob('heybox',$data['user_id'] ?? '');
                if(Tasks::checkTaskPower($data['do'],'heybox')&&empty(Session::get('user.vip_start'))){
                    return resultJson(-1,'您需要开通VIP会员才可以使用该功能');
                }
                if(Jobs::switchState($data['user_id'] ?? '',$data['do'] ?? '')){
                    return resultJson(1,'修改成功');
                }
                else{
                    return resultJson(0,'修改失败');
                }
                break 1;
                case 'timing':$data=Request::post();
                if(!preg_match('/^\d{1,2}:\d{2}$/', trim($data['timing'] ?? ''))){
                    return resultJson(0,'定时格式不正确，应为 HH:mm');
                }
                if(Jobs::where('type','=','heybox')->where('user_id','=',$data['user_id'] ?? '')->where('uid','=',Session::get('user.uid'))->whereNotNull('lastExecute')->find()){
                    Accounts::where('type','=','heybox')->where('user_id','=',$data['user_id'] ?? '')->update(['timing'=>$data['timing'] ?? '']);
                    Jobs::where('type','=','heybox')->where('user_id','=',$data['user_id'] ?? '')->where('uid','=',Session::get('user.uid'))->update(['nextExecute'=>calc_next_execute($data['timing'] ?? '')]);
                    return resultJson(1,'保存成功');
                }
                else{
                    return resultJson(0,'请先等待系统执行后再设定挂机时间');
                }
                break 1;
                default:$data=Request::post();
                $config=serialize(json_decode($data['config'] ?? '', true) ?: []);
                if(Jobs::where('type','=','heybox')->where('user_id','=',$data['user_id'] ?? '')->where('uid','=',Session::get('user.uid'))->where('do','=',$data['do'] ?? '')->update(['data'=>$config])!==false){
                    return resultJson(1,'保存成功');
                }
                else{
                    return resultJson(0,'保存失败');
                }
                break 1;
            }
            break 1;
            case 'logs':$user_id=Request::param('user_id');
            return json(TaskLogs::searchLogs('heybox',$user_id) ?: array());
            break 1;
            case 'reExecute':$user_id=Request::post('user_id');
            $account=Accounts::where('user_id','=',$user_id)->find();
            if(empty(config('sys.reExecute_time'))||config('sys.reExecute_time')==null){
                $reExecute_time=300;
            }
            else{
                $reExecute_time=config('sys.reExecute_time');
            }
            if($account && Session::get('user.uid')==$account['uid']){
                $query=Jobs::where('user_id','=',$user_id)->where('type','=','heybox')->where('uid','=',Session::get('user.uid'))->where('state','=',1);
                if(count($query->select())==0){
                    return resultJson(1,'没有需要补挂的任务');
                }
                if($account['cooling']>time()){
                    return resultJson(1,'请勿频繁提交，请等待' . ($account['cooling']-time()) . '秒后再操作');
                }
                Accounts::where('user_id','=',$user_id)->where('type','=','heybox')->update(['cooling'=>time()+$reExecute_time]);
                $query->update(['nextExecute'=>time()]);
                return resultJson(1,'申请补挂成功，请稍后查看任务运行情况');
            }
            else{
                return resultJson(0,'非法操作');
            }
            break 1;
        }
    }
    /**
     * 收款码页面
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
    public function qrcode($act=null){
        $path=root_path(). 'public/static/uploads/';
        switch($act){
            case 'uploads':
            $files=request()->file();
            $type=request()->param('type');
            // 临时解码目录放在 public 之外（runtime），杜绝残留文件被 Web 直接执行
            $tmpDir = runtime_path() . 'qrcode_temp';
            if (!is_dir($tmpDir)) mkdir($tmpDir, 0700, true);
            try{
                // 规则 key 必须与表单字段名一致，否则校验会被整体跳过
                foreach($files as $file){
                    validate(['file'=>'fileSize:10240|fileExt:jpg,jpeg,png|image'])->check(['file'=>$file]);
                }
                foreach($files as $file){
                    $saved = null;
                    try{
                        $saved = $file->move($tmpDir, bin2hex(random_bytes(16)) . '.img');
                        // Zxing 解码库存在 PHP 8.1 浮点转整型弃用，解码期间临时忽略该级别告警
                        $oldReporting = error_reporting();
                        error_reporting($oldReporting & ~E_DEPRECATED);
                        try { $qrcode=new QrReader($saved->getPathname()); $url=$qrcode->text(); }
                        finally { error_reporting($oldReporting); }
                        if(!$url){
                            return resultJson(0,'二维码识别失败');
                        }
                        $url=(string)$url;
                        if($type=='alipay'&&!str_contains($url,'qr.alipay.com')){
                            return resultJson(0,'请上传正确的支付宝收款码');
                        }
                        elseif($type=='qq'&&!str_contains($url,'i.qianbao.qq.com')){
                            return resultJson(0,'请上传正确的QQ收款码');
                        }
                        elseif($type=='wechat'&&(!str_contains($url,'wxp://')&&!str_contains($url,'wx.tenpay.com'))){
                            return resultJson(0,'请上传正确的微信收款码');
                        }
                        return resultJson(1,'识别成功',['type'=>$type,'url'=>$url]);
                    }
                    finally{
                        if($saved && is_file($saved->getPathname())) @unlink($saved->getPathname());
                    }
                }
            }
            catch(ValidateException $e){
                return resultJson(0,'非法操作');
            }
            catch(\Throwable $e){
                // 非图片内容会让 image 规则抛 ErrorException（GD 解析失败），按非法文件处理
                return resultJson(0,'非法操作');
            }
            return resultJson(0,'未知错误');
            break 1;
            case 'create':$data=Request::Post();
            if(!str_contains($data['alipay_url'] ?? '','qr.alipay.com')){
                return resultJson(0,'请上传正确的支付宝收款码');
            }
            elseif(!str_contains($data['qq_url'] ?? '','i.qianbao.qq.com')){
                return resultJson(0,'请上传正确的QQ收款码');
            }
            elseif(!str_contains($data['wechat_url'] ?? '','wxp://')&&!str_contains($data['wechat_url'] ?? '','wx.tenpay.com')){
                return resultJson(0,'请上传正确的微信收款码');
            }
            if(empty(Session::get('user.vip_start'))){
                return resultJson(-1,'您需要开通VIP会员才可以使用该功能');
            }
            if(Accounts::where('user_id','=',$data['name'] ?? '')->where('uid','<>',Session::get('user.uid'))->find()){
                return resultJson(-1,'系统已存在该识别码，无法继续添加');
            }
            else{
                $data+=['type'=>'qq','uid'=>Session::get('user.uid'),'user_id'=>$data['name'] ?? '',];
                try{
                    validate(\app\index\validate\Qrcode::class)->scene('create')->check($data);
                }
                catch(ValidateException $e){
                    return resultJson(-1,$e->getMessage());
                }
                $length=mb_strlen($data['name'] ?? '','UTF-8');
                if($length>6){
                    return resultJson(0,'识别码最大限制6个字数');
                }
                $new_data=['alipay_url'=>$data['alipay_url'] ?? '','qq_url'=>$data['qq_url'] ?? '','wechat_url'=>$data['wechat_url'] ?? '','name'=>$data['name'] ?? ''];
                $add=Accounts::addQrcode('qrcode',$data['name'] ?? '',$new_data);
                $addData=$add->getData();
                $info=Accounts::findByUserId($data['name'] ?? '');
                if(($addData['code'] ?? 0)==1 && $info){
                    $url=url('index/index/qrcode',['name'=>$info['user_id']],'html',true)->build();
                    $qr=new Qrcode();
                    ob_start();
                    $qr->png($url,false,'L',18,2);
                    $image_url=base64_encode(ob_get_contents());
                    ob_end_clean();
                    return resultJson(1,'生成成功',$image_url);
                }
                else{
                    return resultJson(0,'生成失败，请检查配额是否足够');
                }
            }
            break 1;
            case 'delete':$user_id=Request::post('user_id');
            if(Accounts::delQrcodeByUserId($user_id)){
                return resultJson(1,'删除成功');
            }
            else{
                return resultJson(0,'删除失败');
            }
            break 1;
        }
    }
    /**
     * user 操作
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
    public function user($act=null){
        switch($act){
            case 'profile':$data=Request::Post();
            try{
                validate(\app\index\validate\Users::class)->scene('profile')->check($data);
            }
            catch(ValidateException $e){
                return resultJson(-1,$e->getMessage());
            }
            // 资料未改动时 update 返回 0 行，属正常成功，不能报失败
            if(Users::updateByUid(Session::get('user.uid'),['nickname'=>$data['nickname'] ?? '','qq'=>$data['qq'] ?? '','mail'=>$data['mail'] ?? '']) !== false){
                return resultJson(1,'修改成功');
            }
            else{
                return resultJson(0,'修改失败');
            }
            break 1;
            case 'passWord':$data=Request::post();
            $result=Users::changePassWord(Session::get('user.uid'),$data);
            return $result;
            break 1;
            case 'qqLogin':$call_back=get_Domain(). 'index/oauth/qq_set_callback';
            // QQ 授权云端 API（自建服务后配置 sys.qq_oauth_api）
            $cloud_api=config('sys.qq_oauth_api') ?: '';
            $state=md5(uniqid((string)rand(),TRUE));
            cookie('oauth_state',$state);
            $type='qqlogin';
            $login_url=$cloud_api . '?state=' . $state . '&type=' . $type . '&redirect_uri=' . $call_back;
            return resultJson(1,'获取成功',['url'=>$login_url]);
            break 1;
            case 'unset_qqLogin':if(Users::where('uid','=',Session::get('user.uid'))->update(['token'=>null,])){
                return resultJson(1,'解除绑定成功');
            }
            else{
                return resultJson(0,'未知错误');
            }
            break 1;
        }
    }
    /**
     * shop 操作
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
    public function shop($act=null){
        $method=config('sys.OrderPlacementMethod');
        $agent=Session::get('user.agent');
        switch($act){
            case 'buy':$data=Request::post();
            if($data==null){
                return resultJson(0,'参数错误');
            }
            if(($method==0||$method==1)||($method==2&&$agent)){
                if(($data['pay_type'] ?? '')=='ypay'&&($data['shop'] ?? '')=='vip'){
                    return Pays::YpayVip($data);
                }
                elseif(($data['pay_type'] ?? '')=='ypay'&&($data['shop'] ?? '')=='quota'){
                    return Pays::YpayQuota($data);
                }
                else{
                    return Pays::Submit_Pay($data);
                }
            }
            else{
                return resultJson(0,'站点暂未开通在线支付下单');
            }
            break 1;
            case 'activate':if($method==0||$method==2){
                $data=Request::post();
                if($data==null){
                    return resultJson(0,'参数错误');
                }
                return Kms::activate($data);
            }
            else{
                return resultJson(0,'站点暂未开通卡密下单');
            }
            break 1;
        }
    }
    /**
     * agent 操作
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
    public function agent($act=null){
        switch($act){
            case 'kmList':return json(Kms::getMyList() ?: array());
            break 1;
            case 'delKm':$id=Request::post('id');
            if(Kms::where('id','=',$id)->where('uid','=',Session::get('user.uid'))->delete()){
                return resultJson(1,'删除成功');
            }
            else{
                return resultJson(0,'删除失败');
            }
            break 1;
            case 'delUsedKm':if(Kms::where('useid','<>','0')->where('uid','=',Session::get('user.uid'))->where('zid','=',WEB_ID)->delete()){
                return resultJson(1,'清空成功');
            }
            else{
                return resultJson(0,'没有可清空的卡密');
            }
            break 1;
            case 'delNotUsedkm':if(Kms::where('useid','=','0')->where('uid','=',Session::get('user.uid'))->where('zid','=',WEB_ID)->delete()){
                return resultJson(1,'清空成功');
            }
            else{
                return resultJson(0,'没有可清空的卡密');
            }
            break 1;
            case 'getPrice':$data=Request::post();
            // 购买数量必须为正整数（防止负数/超大值/非数字）
            if(empty($data['num']) || !is_numeric($data['num']) || $data['num'] <= 0 || $data['num'] > 999){
                return resultJson(0,'购买数量必须为 1-999 之间的整数');
            }
            switch($data['type'] ?? ''){
                case 'vip':$oprice=(float)($data['num'] ?? 0)*(float)config('sys.vip_price_' . ($data['value'] ?? 0));
                $zk=config('sys.agent_give_z_' . Session::get('user.agent'). '');
                $price=round($oprice*$zk/10,2);
                $value = (int)($data['value'] ?? 0);
                if($value==5||$value==6){
                    $price=['name'=>'VIP卡密','value'=>is_Trial_Vip_Day($value). ' 天','num'=>($data['num'] ?? 0) . ' 张','oprice'=>$oprice . '元','zk'=>$zk . '折','price'=>$price . '元'];
                }
                else{
                    $price=['name'=>'VIP卡密','value'=>is_Vip_Month($value). ' 个月','num'=>($data['num'] ?? 0) . ' 张','oprice'=>$oprice . '元','zk'=>$zk . '折','price'=>$price . '元'];
                }
                return resultJson(1,'获取成功',$price);
                break 1;
                case 'quota':$oprice=(float)($data['num'] ?? 0)*(float)config('sys.quota_price_' . ($data['value'] ?? 0));
                $zk=config('sys.agent_give_z_' . Session::get('user.agent'). '');
                $price=round($oprice*$zk/10,2);
                $price=['name'=>'配额卡密','value'=>is_Quota_Num((int)($data['value'] ?? 0)). ' 个','num'=>($data['num'] ?? 0) . ' 张','oprice'=>$oprice . '元','zk'=>$zk . '折','price'=>$price . '元'];
                return resultJson(1,'获取成功',$price);
                break 1;
                case 'agent':$oprice=(float)($data['num'] ?? 0)*(float)config('sys.agent_price_' . ($data['value'] ?? 0));
                $zk=config('sys.agent_give_z_' . Session::get('user.agent'). '');
                $price=round($oprice*$zk/10,2);
                $price=['name'=>'代理卡密','value'=>is_Agent_Name($data['value'] ?? ''). '','num'=>($data['num'] ?? 0) . ' 张','oprice'=>$oprice . '元','zk'=>$zk . '折','price'=>$price . '元'];
                return resultJson(1,'获取成功',$price);
                break 1;
                default:
                    return resultJson(0,'参数错误');
            }
            break 1;
            case 'add':$data=Request::post();
            switch($data['type'] ?? ''){
                case 'vip':case 'quota':case 'agent':try{
                    validate(\app\index\validate\Kms::class)->scene('add')->check($data);
                }
                catch(ValidateException $e){
                    return resultJson(-1,$e->getMessage());
                }
                return Kms::agent_add($data);
                default:
                    return resultJson(0,'参数错误');
                break 1;
            }
            break 1;
        }
    }
    /**
     * clearCache 操作
     *
     * @return mixed
     */
    public function clearCache(){
        // 仅管理员可清（普通用户调用会造成性能抖动）
        if(empty(Session::get('user.power')) || Session::get('user.power') < 6){
            return resultJson(0,'非法操作');
        }
        if(opcache_reset()){
            return resultJson(1,'清理缓存成功');
        }
        return resultJson(0,'清理失败，OPcache 未启用');
    }
}