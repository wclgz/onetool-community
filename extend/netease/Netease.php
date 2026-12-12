<?php
namespace Netease;
use GuzzleHttp\Client;
use GuzzleHttp\Pool;
use GuzzleHttp\Psr7\Request;
class Netease{
    public $cookiezt;
    protected $userId;
    protected $csrf;
    protected $musicu;
    protected $config;
    protected $cookie;
    protected $musician_song_id;
    protected $_MINI_MODE=false;
    protected $_MODULUS="00e0b509f6259df8642dbc35662901477df22677ec152b5ff68ace615bb7b725152b3ab17a876aea8a5aa76d2e417629ec4ee341f56135fccf695280104e0312ecbda92557c93870114af6c9d05c4f7f0c3685b7a46bee255932575cce10b424d813cfe4875d3e82047b97ddef52741d546b8e289dc6935b3ece0462db0a22b8e7";
    protected $_NONCE="0CoJUm6Qyw8W8jud";
    protected $_PUBKEY="010001";
    protected $_VI="0102030405060708";
    protected $_USERAGENT="Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/101.0.4951.64 Safari/537.36 Edg/101.0.1210.53";
    protected $_COOKIE="__remember_me=true; appver=8.7.01;";
    protected $_REFERER="https://music.163.com/";
    protected $_epiKey="e82ckenh8dichen8";
    protected $_secretKey="TA3YiYCfY2dDJQgg";
    protected $_encSecKey="84ca47bca10bad09a6b04c5c927ef077d9b9f1e37098aa3eac6ea70eb59df0aa28b691b7e75e4f1f9831754919ea784c8f74fbfadf2898b0be17849fd656060162857830e241aba44991601f137624094c114ea8d17bce815b0cd4e5b8e2fbaba978c6d1d14dc3d1faf852bdd28818031ccdaaa13a6018e1024e2aae98844210";
    protected $resourceTypeMap=["0"=>"R_SO_4_","1"=>"R_MV_5_","2"=>"A_PL_0_","3"=>"R_AL_3_","4"=>"A_DJ_1_","5"=>"R_VI_62_","6"=>"A_EV_2_"];
    protected array $up_res1=[];
    protected array $up_res2=[];
    protected array $up_res3=[];
    public function __construct($userId=null,$csrf=null,$musicu=null,$config=[]){
        $this->userId=$userId;
        $this->csrf=$csrf;
        $this->musicu=$musicu;
        $this->config=$config;
        if($musicu&&$csrf){
            $this->cookie="__csrf=" .$this->csrf. "; MUSIC_U=" .$musicu. ";";
        }
        else{
            $this->cookie="";
        }
    }
    /**
     * 发送 HTTP 请求
     *
     * @param mixed $method        请求方法
     * @param mixed $url           请求地址
     * @param mixed $params        参数
     * @param mixed $cookie        Cookie
     * @param mixed $os            客户端类型（app/pc/other）
     * @param mixed $proxy    
     * @param mixed $header        请求头
     * @param mixed $json     
     * @param mixed $multipart
     *
     * @return mixed
     */
    protected function curl(string $method='',string $url='',array $params=[],string $cookie=null,string $os='pc',bool $proxy=false,array $header=[],array $json=[],array $multipart=[]):array{
        $configs=['timeout'=>30.0,'http_errors'=>false,'verify'=>true,];
        $headers=['User-Agent'=>$this->_USERAGENT,'Referer'=>$this->_REFERER,'Cookie'=>'os=' . $os . ';' . $this->_COOKIE . $cookie,'X-Real-IP'=>$this->randIP(),'Content-Type'=>'application/x-www-form-urlencoded'];
        if(!empty($headers)){
            $headers=array_merge($headers,$header);
        }
        if(config('sys.is_netease_proxy')==1&&$proxy==true&&config('sys.netease_proxy_host')){
            $plantxt='orderno=' . config('sys.netease_proxy_orderno'). ',secret=' . config('sys.netease_proxy_secret'). ',timestamp=' . time();
            $authorization=strtoupper(md5($plantxt));
            $proxyHost = config('sys.netease_proxy_host') ?: '';
            $proxy_config=['proxy'=>$proxyHost,];
            $proxy_header=['Proxy-Authorization'=>'sign=' . $authorization . '&orderno=' . config('sys.netease_proxy_orderno'). '&timestamp=' . time(),];
            $configs=array_merge($configs,$proxy_config);
            $headers=array_merge($headers,$proxy_header);
        }
        $Client=new Client($configs);
        $data=['connect_timeout'=>30,'headers'=>$headers];
        if($method=='POST'){
            if($json){
                $data['headers']['Content-Type']="application/json";
                $data['json']=$json;
            }
            elseif($multipart){
                $data['multipart']=$multipart;
            }
            else{
                $data['form_params']=$params;
            }
        }
        else{
            $data['query']=$params;
        }
        $response=$Client->request($method,$url,$data);
        $header='';
        foreach($response->getHeaders()as $name=>$values){
            $header .=$name . ': ' . implode(', ',$values). "
";
        }
        return['header'=>$header,'body'=>$response->getBody()->getContents(),];
    }
    function randIP(){
        $ip_long=array(array('607649792','608174079'),array('1038614528','1039007743'),array('1783627776','1784676351'),array('2035023872','2035154943'),array('2078801920','2079064063'),array('-1950089216','-1948778497'),array('-1425539072','-1425014785'),array('-1236271104','-1235419137'),array('-770113536','-768606209'),array('-569376768','-564133889'),);
        $rand_key=mt_rand(0,9);
        $ip=long2ip(mt_rand($ip_long[$rand_key][0],$ip_long[$rand_key][1]));
        return $ip;
    }
    /**
     * 网易云 eapi 参数加密
     *
     * @param mixed $url           请求地址
     * @param mixed $raw           原始内容
     *
     * @return mixed
     */
    protected function eapi_prepare($url,$raw):array{
        $text=json_encode($raw);
        $message="nobody" .${
            "url"
        }
        . "use" .${
            "text"
        }
        . "md5forencrypt";
        $digest=md5($message);
        $params=$url. "-36cd479b6b5-" .${
            "text"
        }
        . "-36cd479b6b5-" .${
            "digest"
        }
        ;
        $data['params']=strtoupper(bin2hex(base64_decode($this->eapi_aes_encode($params,$this->_epiKey))));
        return $data;
    }
    /**
     * AES 加密（网易云 eapi）
     *
     * @param mixed $secretData
     * @param mixed $secret    
     *
     * @return mixed
     */
    protected function eapi_aes_encode($secretData,$secret){
        return openssl_encrypt($secretData,'aes-128-ecb',$secret);
    }

    /**
     * 登录
     *
     * @param mixed $cell       
     * @param mixed $pwd           密码
     * @param mixed $countrycode
     *
     * @return mixed
     */
    public function login(string $cell,string $pwd,string $countrycode='86'){
        $url="https://music.163.com/weapi/w/login/cellphone";
        $data=array("phone"=>$cell,"countrycode"=>$countrycode,"password"=>$pwd,"rememberLogin"=>"true");
        $data=$this->curl("POST",$url,$this->prepare($data),'','android',true);
        $arr=json_decode($data['body'],true);
        if(!is_array($arr)||!array_key_exists('code',$arr)||$arr['code']==400){
            return resultArray(201,'登录失败,未知异常');
        }
        elseif($arr['code']==200){
            preg_match('/MUSIC_U=(.*?)\;/',$data['header'],$musicu);
            preg_match('/__csrf=(.*?)\;/',$data['header'],$csrf);
            $data=['user_id'=>$arr['profile']['userId'],'nickname'=>$arr['profile']['nickname'],'avatar'=>$arr['profile']['avatarUrl'],'musicu'=>$musicu[1],'csrf'=>$csrf[1],];
            return resultArray(200,'登录成功',$data);
        }
        else{
            return resultArray(202,$arr['message']);
        }
    }
    /**
     * 网易云 weapi 参数加密
     *
     * @param mixed $raw           原始内容
     *
     * @return mixed
     */
    protected function prepare($raw):array{
        $data['params']=$this->aes_encode(json_encode($raw),$this->_NONCE);
        $data['params']=$this->aes_encode($data['params'],$this->_secretKey);
        $data['encSecKey']=$this->_encSecKey;
        return $data;
    }
    /**
     * AES 加密
     *
     * @param mixed $secretData
     * @param mixed $secret    
     *
     * @return mixed
     */
    protected function aes_encode($secretData,$secret){
        return openssl_encrypt($secretData,'aes-128-cbc',$secret,false,$this->_VI);
    }

    /**
     * 发送 HTTP 请求
     *
     * @param mixed $url           请求地址
     * @param mixed $data          数据数组
     * @param mixed $cookie        Cookie
     * @param mixed $os            客户端类型（app/pc/other）
     * @param mixed $proxy 
     * @param mixed $header        请求头
     *
     * @return mixed
     */
    protected function get_curl(string $url,$data=null,string $cookie=null,string $os='pc',bool $proxy=false,array $header=[]){
        $curl=curl_init();
        curl_setopt($curl,CURLOPT_URL,$url);
        $httpheader[]="Accept: */*";
        $httpheader[]="Accept-Language: zh-CN,zh;q=0.8";
        $httpheader[]="Connection: keep-alive";
        $httpheader[]="X-Real-IP: " . $this->randIP();
        $httpheader[]="X-Forwarded-For: " . $this->randIP();
        $httpheader[]="Content-Type: application/x-www-form-urlencoded";
        if($data){
            if(is_array($data))$data=http_build_query($data);
            curl_setopt($curl,CURLOPT_POSTFIELDS,$data);
            curl_setopt($curl,CURLOPT_POST,1);
        }
        if(config('sys.is_netease_proxy')==1&&$proxy==true&&config('sys.netease_proxy_host')){
            $plantxt='orderno=' . config('sys.netease_proxy_orderno'). ',secret=' . config('sys.netease_proxy_secret'). ',timestamp=' . time();
            $authorization=strtoupper(md5($plantxt));
            $httpheader[]="Proxy-Authorization: sign=" . $authorization . "&orderno=" . config('sys.netease_proxy_orderno'). "&timestamp=" . time();
            curl_setopt($curl,CURLOPT_PROXYTYPE,CURLPROXY_HTTP);
            curl_setopt($curl,CURLOPT_PROXY,config('sys.netease_proxy_host') ?: '');
        }
        curl_setopt($curl,CURLOPT_HTTPHEADER,$httpheader);
        curl_setopt($curl,CURLOPT_SSL_VERIFYPEER,true);
        curl_setopt($curl,CURLOPT_SSL_VERIFYHOST,2);
        curl_setopt($curl,CURLOPT_RETURNTRANSFER,1);
        curl_setopt($curl,CURLOPT_CONNECTTIMEOUT,10);
        curl_setopt($curl,CURLOPT_COOKIE,'os=' . $os . '; ' . $this->_COOKIE . $cookie);
        curl_setopt($curl,CURLOPT_HEADER,1);
        curl_setopt($curl,CURLOPT_USERAGENT,$this->_USERAGENT);
        $ret=curl_exec($curl);
        $headerSize=curl_getinfo($curl,CURLINFO_HEADER_SIZE);
        $header=substr($ret,0,$headerSize);
        $body=substr($ret,$headerSize);
        $ret=array();
        $ret['header']=$header;
        $ret['body']=$body;
        curl_close($curl);
        return $ret;
    }

    /**
     * 获取每日推荐歌单
     *
     * @param mixed $limit         数量限制
     *
     * @return mixed
     */
    public function personalized($limit){
        $url="https://music.163.com/weapi/personalized/playlist?csrf_token=" . $this->csrf;
        $data=array("limit"=>$limit,"total"=>"true","n"=>1000,);
        $json=$this->get_curl($url,$this->prepare($data),$this->cookie);
        $json=json_decode($json['body'],true);
        if(isset($json['code'])&&$json['code']==-601){
            return '{body: {"code":0, "message": "状态已失效"}}';
        }
        $list=[];
        foreach($json["result"]as $i=>$k){
            $list[$i]=$k["id"];
        }
        return $list;
    }
    /**
     * 获取推荐歌曲 ID
     *
     * @param mixed $playlist_id
     *
     * @return mixed
     */
    public function getsongid($playlist_id){
        $url='https://music.163.com/weapi/v3/playlist/detail?csrf_token=' . $this->csrf;
        $data=array('id'=>$playlist_id,'total'=>'true','limit'=>1000,'n'=>1000,'offset'=>0,);
        $json=$this->curl("POST",$url,$this->prepare($data),$this->cookie,'android');
        $json=json_decode($json['body'],1);
        return $json["playlist"]["trackIds"];
    }
    /**
     * 每日 300 首任务
     *
     * @return mixed
     */
    public function daka_new(){
        $listenSongs=json_decode($this->detail($this->userId)['body'],true)['listenSongs']??[];
        $playlists=$this->get_search_playlist();
        if(empty($playlists) || !is_array($playlists)){
            return resultArray(0, '没有可用的歌单，打卡未执行');
        }
        if(($this->config['daka_music_from'] ?? '')=='highquality'){
            $playlists=array_merge($playlists,$this->get_highquality_playlist(300));
            shuffle($playlists);
        }
        else{
            $playlists=array_merge($playlists,$this->personalized(300));
            shuffle($playlists);
        }
        $ids=[];
        $count=0;
        $total=400;
        // 空歌单或长期重复歌曲不能造成死循环
        for($i=0;
        sizeof($ids)<$total && $i<200;
        $i++){
            shuffle($playlists);
            $songs=$this->playlist_detail($playlist_id=$playlists[rand(0,sizeof($playlists)-1)])["playlist"]["tracks"];
            for($k=0;
            sizeof($ids)<$total&&$k<sizeof($songs);
            $k++){
                // 重复歌曲不计入本次打卡数量
                $existingIds = array_column(array_column($ids, 'json'), 'id');
                if(in_array($songs[$k]['id'], $existingIds, true)){
                    continue 1;
                }
                $ids[$count]["action"]="play";
                $ids[$count]["json"]["download"]=0;
                $ids[$count]["json"]["end"]="ui";
                $ids[$count]["json"]["id"]=$songs[$k]["id"];
                $ids[$count]["json"]["source"]="list";
                $ids[$count]["json"]["sourceId"]=$playlist_id;
                $ids[$count]["json"]["time"]=ceil($songs[$k]["dt"]/1000);
                $ids[$count]["json"]["type"]="song";
                $ids[$count]["json"]["wifi"]=0;
                $count++;
            }
        }
        $data=json_encode($ids);
        $url="https://music.163.com/weapi/feedback/weblog?csrf_token=" . $this->csrf;
        $this->curl("POST",$url,$this->prepare(array("logs"=>$data,'csrf_token'=>$this->csrf)),$this->cookie);
        return resultArray(200,"累计听歌" .$listenSongs. "首，本次打卡" .count($ids). "首");
    }
    /**
     * 获取歌单详情
     *
     * @param mixed $uid           用户 UID
     *
     * @return mixed
     */
    public function detail($uid){
        $url="https://music.163.com/weapi/v1/user/detail/" .${
            "uid"
        }
        ;
        return $this->get_curl($url,$this->prepare(null),$this->cookie);
    }
    /**
     * 搜索歌单
     *
     * @param mixed $keywords
     * @param mixed $type          平台类型（netease/bilibili/...）
     * @param mixed $limit         数量限制
     *
     * @return mixed
     */
    public function get_search_playlist($keywords='冷门',$type=1000,$limit=100){
        $keywords=['冷门','小众','冷','没人听的','脑残','高级感vlog','没人听','难听','无人','奇怪','????'];
        shuffle($keywords);
        $url='https://music.163.com/api/cloudsearch/pc';
        $data=['s'=>$keywords[array_rand($keywords)],'type'=>$type,'limit'=>$limit,'offset'=>rand(0,299),'total'=>true,];
        $json=$this->curl("POST",$url,$data);
        $json=json_decode($json['body'],true);
        $list=[];
        foreach($json['result']['playlists']as $key=>$value){
            $list[]=$value['id'];
        }
        return $list;
    }
    /**
     * 获取精品歌单
     *
     * @param mixed $limit         数量限制
     * @param mixed $before
     *
     * @return mixed
     */
    public function get_highquality_playlist($limit,$before=0){
        $url='https://music.163.com/weapi/playlist/highquality/list';
        $tags=['全部','华语','欧美','韩语','日语','粤语','小语种','运动','ACG','影视原声','流行','摇滚','后摇','古风','民谣','轻音乐','电子','器乐','说唱','古典','爵士'];
        shuffle($tags);
        $cat_random=array_rand($tags);
        $data=['cat'=>$tags[$cat_random],'limit'=>$limit,'lasttime'=>$before,'total'=>true,];
        $json=$this->curl("POST",$url,$this->prepare($data));
        $json=json_decode($json['body'],true);
        $list=[];
        foreach($json['playlists']as $key=>$value){
            $list[]=$value['id'];
        }
        return $list;
    }
    /**
     * 歌单详情
     *
     * @param mixed $playlist_id
     *
     * @return mixed
     */
    public function playlist_detail($playlist_id){
        $url="https://music.163.com/weapi/v3/playlist/detail";
        $data=array('id'=>$playlist_id,'total'=>"true",'limit'=>1000,'n'=>1000,'offset'=>0,);
        $json=$this->curl("POST",$url,$this->prepare($data),'','android');
        return json_decode($json['body'],true);
    }


    /**
     * 听歌任务
     *
     * @return mixed
     */
    public function listen(){
        $songid=$this->config['songid'];
        $times=$this->config['times'];
        $song=$this->get_songs_detail($songid);
        $song_detail=json_decode($song['body'],true);
        $client=new Client(['verify'=>true]);
        $requests=function($songid,$times,$song_detail){
            $uri="https://music.163.com/weapi/feedback/weblog?csrf_token=" . $this->csrf;
            for($i=0;
            $i<$times;
            $i++){
                $headers=['Content-Type'=>'application/x-www-form-urlencoded','Cookie'=>$this->cookie];
                $ids[$i]["action"]="play";
                $ids[$i]["json"]["download"]=0;
                $ids[$i]["json"]["end"]="ui";
                $ids[$i]["json"]["id"]=$songid;
                $ids[$i]["json"]["sourceId"]="";
                $ids[$i]["json"]["time"]=ceil($song_detail['songs'][0]['dt']/1000);
                $ids[$i]["json"]["type"]="song";
                $ids[$i]["json"]["wifi"]=0;
                $data=json_encode($ids);
                $post=http_build_query($this->prepare(array('logs'=>$data,'csrf_token'=>$this->csrf)));
                yield new Request('POST',$uri,$headers,$post);
            }
        }
        ;
        $pool=new Pool($client,$requests($songid,$times,$song_detail),['concurrency'=>16,'fulfilled'=>function($response){
        }
        ,]);
        $promise=$pool->promise();
        $promise->wait();
        return resultArray(200,'歌曲ID：' . $songid . ' 成功播放' . $times . '次');
    }
    /**
     * 获取歌曲详情
     *
     * @param mixed $songids
     *
     * @return mixed
     */
    public function get_songs_detail($songids){
        $url='https://music.163.com/weapi/v3/song/detail';
        $songid='[';
        $songids=explode(',',$songids);
        foreach($songids as $arr){
            $songid .='{"id":' . $arr . '},';
        }
        $songid=substr($songid,0,strlen($songid)-1);
        $songid .=']';
        $data=array('c'=>$songid);
        return $this->curl('POST',$url,$this->prepare($data));
    }
    /**
     * 每日签到
     *
     * @return mixed
     */
    public function sign(){
        $url="https://music.163.com/weapi/point/dailyTask";
        $data=array("type"=>1);
        $ret=$this->get_curl($url,$this->prepare($data),$this->cookie);
        $arr=json_decode($ret['body'],true);
        if(!is_array($arr)||!isset($arr['code'])){
            return resultArray(0,'签到失败：响应解析失败');
        }
        if($arr['code']==301){
            $this->cookiezt=1;
            return resultArray(0,'登录态已失效，请更新账号');
        }
        if($arr['code']==200){
            return resultArray(200,'每日签到成功');
        }
        // -2 已签到等其它码按实际消息返回，不再无条件报成功
        return resultArray(0,'签到未完成：' . ($arr['message'] ?? 'code=' . $arr['code']));
    }
    /**
     * 合伙人评分
     *
     * @return mixed
     */
    public function evaluate(){
        $url="https://mp.music.163.com/weapi/music/partner/daily/task/get";
        $res=$this->get_curl($url,$this->prepare(array('csrf_token'=>$this->csrf)),$this->cookie);
        $arr=json_decode($res['body'],true);
        if($arr['code']==200&&!empty($arr['data'])){
            return $this->evaluate_Execute($arr);
        }
        else{
            return resultArray(201,'你还不是合伙人，无法评分');
        }
    }
    /**
     * 评分执行
     *
     * @param mixed $data          数据数组
     *
     * @return mixed
     */
    public function evaluate_Execute($data){
        $star=explode(',',$this->config['evalueate_star'] ?? '');
        $starMin=is_numeric($star[0] ?? '') ? (int)$star[0] : 2;
        $starMax=is_numeric($star[1] ?? '') ? (int)$star[1] : 3;
        $star=rand($starMin,$starMax);
        $url="https://mp.music.163.com/weapi/music/partner/work/evaluate";
        $info=array("taskId"=>$data['data']['id'],"csrf_token"=>$this->csrf);
        $array=[];
        foreach($data['data']['works']as $xh=>$work){
            $info['score']=$star;
            $info['tags']=$star . '-A-1';
            $info['workId']=$work['work']['id'];
            $res=$this->get_curl($url,$this->prepare($info),$this->cookie);
            $array[$xh]['code']=json_decode($res['body'],1)['code'];
            $array[$xh]['id']=$work['work']['id'];
            $array[$xh]['message']=json_decode($res['body'],1)['message'];
        }
        return resultArray(200,'音乐合伙人歌曲评分成功');
    }
    /**
     * 获取登录二维码 key
     *
     * @return mixed
     */
    public function get_qr_key(){
        $url="https://music.163.com/weapi/login/qrcode/unikey";
        $data=array('type'=>1,);
        $res=$this->get_curl($url,$this->prepare($data));
        $json=json_decode($res['body'],true);
        return $json['unikey'];
    }
    /**
     * 扫码登录
     *
     * @param mixed $key           键/标识
     *
     * @return mixed
     */
    public function qrLogin($key){
        $url="https://music.163.com/weapi/login/qrcode/client/login";
        $postData=array('key'=>$key,'type'=>1);
        $data=$this->get_curl($url,$this->prepare($postData));
        $arr=json_decode($data['body'],true);
        if($arr['code']==803){
            preg_match_all('/MUSIC_U=(.*?)\;/',$data['header'],$musicu);
            preg_match_all('/__csrf=(.*?)\;/',$data['header'],$csrf);
            // 未取到凭证时明确失败，避免后续空索引
            if(empty($musicu[1][0])||empty($csrf[1][0])){
                return resultArray(0,'登录凭证获取失败，请重试');
            }
            $cookie="__csrf=" .$csrf[1][0]. "; MUSIC_U=" .$musicu[1][0];
            $profile=$this->getInfo($key,$csrf[1][0],$cookie);
            $arr2=json_decode($profile['body'],true);
            if($arr2['code']==200){
                $data=['user_id'=>$arr2['profile']['userId'],'nickname'=>$arr2['profile']['nickname'],'avatar'=>$arr2['profile']['avatarUrl'],'musicu'=>$musicu[1][0],'csrf'=>$csrf[1][0],];
                return resultArray(200,'登录成功',$data);
            }
            else{
                return resultArray(0,'获取用户个人信息失败');
            }
        }
        elseif($arr['code']==801){
            return resultArray(-1,'请使用网易云音乐APP扫描二维码');
        }
        elseif($arr['code']==800){
            return resultArray(800,'请重新获取二维码');
        }
        else{
            return resultArray(0,$arr['message']);
        }
    }
    /**
     * 获取用户信息
     *
     * @param mixed $key           键/标识
     * @param mixed $csrf          CSRF 令牌
     * @param mixed $cookie        Cookie
     *
     * @return mixed
     */
    public function getInfo($key,$csrf,$cookie){
        $url="https://music.163.com/weapi/w/nuser/account/get?csrf_token=" . $csrf;
        $data=array('key'=>$key,'csrf_token'=>$csrf);
        return $this->get_curl($url,$this->prepare($data),$cookie);
    }
    /**
     * 获取音乐用户信息
     *
     * @return mixed
     */
    public function getMusicUserInfo(){
        $ret=$this->detail($this->userId);
        $musicInfo=json_decode($ret['body'],true);
        $ret2=$this->level();
        $musicInfo2=json_decode($ret2['body'],true);
        if(is_array($musicInfo2)&&array_key_exists("code",$musicInfo2)&&$musicInfo2['code']==200){
            $musicInfo['nextLoginCount']=$musicInfo2['data']['nextLoginCount'];
            $musicInfo['nowLoginCount']=$musicInfo2['data']['nowLoginCount'];
            $musicInfo['nextPlayCount']=$musicInfo2['data']['nextPlayCount'];
            $musicInfo['nowPlayCount']=$musicInfo2['data']['nowPlayCount'];
            return $musicInfo;
        }
        else{
            return false;
        }
    }
    /**
     * 查询用户等级
     *
     * @return mixed
     */
    public function level(){
        $url='https://music.163.com/weapi/user/level?csrf_token=';
        return $this->get_curl($url,$this->prepare(null),$this->cookie);
    }

    /**
     * 每日登录（网易云音乐登录任务）
     *
     * 调用用户等级/信息接口确认登录态有效即算完成；
     * 登录态失效时置 cookiezt 触发账号失效处理。
     */
    public function login_work(){
        $url="https://music.163.com/weapi/user/level";
        $ret=$this->get_curl($url,$this->prepare(array()),$this->cookie);
        $arr=json_decode($ret['body'],true);
        if(isset($arr['code'])&&$arr['code']==301){
            $this->cookiezt=1;
            return resultArray(0,'登录态已失效，请更新账号');
        }
        if(isset($arr['data'])){
            return resultArray(200,'每日登录成功');
        }
        return resultArray(200,'每日登录完成');
    }
    /**
     * 云贝任务
     *
     * @return mixed
     */
    public function yunbei_task(){
        $this->yunbei_sign();
        $this->visit_mall();
        $this->vipcenter_task_external();
        $this->yunbei_rcmd_submit();
        $this->yunbei_tasks();
        $this->livetask();
        sleep(1);
        $res=$this->yunbei_finished_task();
        return resultArray(200,$res['message']);
    }
    /**
     * 云贝签到
     *
     * @return mixed
     */
    public function yunbei_sign(){
        $progress=$this->yunbei_signin_progress('1207signin-1207signin');
        if($progress['data']['today']['todaySignedIn']){
            $stats=$progress['data']['today']['todayStats'];
            $totalYunbei=0;
            foreach($stats as $key=>$stat){
                $currentProgress=$stat['currentProgress'];
                foreach($stat['prizes']as $key=>$prize){
                    if($prize['obtained']==True&&$prize['progress']==$currentProgress){
                        $totalYunbei+=$prize['amount'];
                        return resultArray(200,'重复签到，今天签到共获取' . $totalYunbei . '云贝');
                    }
                }
            }
        }
        $url='https://music.163.com/api/point/dailyTask';
        $data=array('type'=>0);
        $this->get_curl($url,$data,$this->cookie,'android');
        $progress=$this->yunbei_signin_progress('1207signin-1207signin');
        if(!$progress['data']['today']['todaySignedIn']){
            return resultArray(200,'无法确定是否签到成功，请稍后到云贝中心检查云贝是否到账');
        }
        $stats=$progress['data']['today']['todayStats'];
        foreach($stats as $key=>$stat){
            $currentProgress=$stat['currentProgress'];
            foreach($stat['prizes']as $key=>$prize){
                if($prize['obtained']==True&&$prize['progress']==$currentProgress){
                    return resultArray(200,'云贝签到成功，云贝+' . $prize['amount']. '，已签到' . $currentProgress . '天');
                }
            }
        }
    }
    /**
     * 签到进度
     *
     * @param mixed $moduleId
     *
     * @return mixed
     */
    public function yunbei_signin_progress($moduleId){
        $url='https://music.163.com/weapi/act/modules/signin/v2/progress';
        $data=array('moduleId'=>$moduleId);
        $res=$this->get_curl($url,$this->prepare($data),$this->cookie);
        $arr=json_decode($res['body'],true);
        if($arr['code']!=200){
            return resultArray(201,'签到进度获取失败');
        }
        else{
            return $arr;
        }
    }
    /**
     * 访问商城
     *
     * @return mixed
     */
    public function visit_mall(){
        $url='https://music.163.com/weapi/yunbei/task/visit/mall';
        $res=$this->get_curl($url,$this->prepare(null),$this->cookie);
        $arr=json_decode($res['body'],true);
        if($arr['code']&&$arr['code']==200){
            return resultArray(200,'云贝任务：浏览商城成功，云贝+2');
        }
        else{
            return resultArray(201,'云贝任务：浏览商城失败');
        }
    }
    /**
     * 会员中心任务
     *
     * @return mixed
     */
    public function vipcenter_task_external(){
        $url='https://music.163.com/weapi/vipnewcenter/app/level/task/external';
        $data=array('type'=>1);
        $res=$this->get_curl($url,$this->prepare($data),$this->cookie);
        $arr=json_decode($res['body'],true);
        if($arr['code']&&$arr['data']['code']==200){
            return resultArray(200,'云贝任务：浏览会员中心成功，云贝+5');
        }
        else{
            return resultArray(201,'云贝任务：浏览会员中心失败');
        }
    }
    /**
     * 云贝推歌
     *
     * @param mixed $yunbeiNum 
     * @param mixed $reason    
     * @param mixed $scene     
     * @param mixed $fromUserId
     * @param mixed $songid    
     *
     * @return mixed
     */
    public function yunbei_rcmd_submit($yunbeiNum=10,$reason='有些美好会迟到，但音乐能带你找到',$scene='',$fromUserId=-1,$songid=''){
        $url='https://music.163.com/weapi/yunbei/rcmd/song/submit';
        $data=array('songId'=>$this->get_songid(),'reason'=>$reason,'scene'=>$scene,'yunbeiNum'=>$yunbeiNum,'fromUserId'=>$fromUserId,);
        $res=$this->get_curl($url,$this->prepare($data),$this->cookie);
        $arr=json_decode($res['body'],true);
        if($arr['code']&&$arr['code']==200){
            return resultArray(200,'云贝任务：云贝推歌成功，云贝+10');
        }
        else{
            return resultArray(201,'云贝任务：云贝推歌失败');
        }
    }

    /**
     * 已完成任务
     *
     * @return mixed
     */
    public function yunbei_finished_task(){
        $url='https://music.163.com/weapi/usertool/task/todo/query';
        $res=$this->get_curl($url,$this->prepare(null),$this->cookie);
        $arr=json_decode($res['body'],true);
        $count=0;
        foreach($arr['data']as $value){
            if($value['completed']){
                $url='https://music.163.com/weapi/usertool/task/point/receive';
                $data=array('userTaskId'=>$value['userTaskId'],'depositCode'=>$value['depositCode'],);
                $this->get_curl($url,$this->prepare($data),$this->cookie);
                $count+=$value['taskPoint'];
            }
        }
        if($count==0){
            return resultArray(201,'没有待领取的云贝奖励');
        }
        return resultArray(201,'云贝任务完成，预计收益' . $count . '云贝');
    }
    /**
     * 音乐人任务
     *
     * @return mixed
     */
    public function musician_task(){
        $ret=$this->detail($this->userId);
        $arr=json_decode($ret['body'],true);
        if($arr['profile']['mainAuthType']['desc']!='网易音乐人'){
            return resultArray(201,'你还不是音乐人，无法完成任务');
        }
        else{
            $artistId=$arr['profile']['artistId'];
            $musician_album_list=$this->musician_album_list();
            $this->musician_song_id=$this->album($musician_album_list[0]['id'])[0];
        }
        $this->musician_sign();
        $this->artist_homepage($artistId);
        $this->watch_teaching_video();
        $this->share_resource();
        $this->musician_publishComment();
        $this->musician_sendPrivateMsg();
        $this->shareyourself();
        $this->publishMlog();
        $requestsArray=[];
        $guesswhatsthis=["twice"=>"b%2BY6HxCvzEJucZPfFPghGf8qnMlgfts75Y8Tv1%2Fwj8D1co85yWZ4WbqbB%2F2xnbnbKPxR0hlRQX3xj%2Bk9Ni6mwPMUZYUcdAiGRReWVGStRemXZxbvZKvt54YhbiUiSSAnrVGGcVEc3BEESZ5sILYBrg9yv9E1RKbXyz%2Bm6LcplvYpzi313RhKzubLxGG12gJybcI7mKpvyTK3XE9AlDwT7Q%3D%3D&encSecKey=268bf528d91e2a7ba71ab5cd9362f56fec01577049f2608613a5934994f02ee394c5a2dde1ef67234201b4d1a93769dd0e40efceeb79219fd025835c077425e47f1421f60cf7d2df2ffc7a9224a7afb23bfcb8372a6a9f369a84239a9b492b037d6d7d48fdfd7424f108ef68fb7e43ff2e0047dce34bd27198645a565d290b1c","e%2BH4%2B5AJ6EiE4wVe2hzyC%2Fe0c%2BuFrxXPZtwDnpnLvpTJ7CuLlxFFkZ0%2FIrmpcfv%2FpQMiSf2%2B8P%2F81z%2BlhHSE30XqnjtH2NuZPOTxb2iS4C9eBldNFGGgxHJtBH6uRBUILnoQRA6n1eAAvwQoU0dTS%2FXLb980K%2BTta2Hm8sW8tD0ijy%2BsQGvcBm9g817hrIatjp5BO6iDpvX5%2Fm7qWBMQmQ%3D%3D&encSecKey=9d6c5cd5304e1d858b4a128df444e7c5452521af1208eae5da9783067eb619f9a4b07d752243a70461b825fa052bb3e22e95fc67c55e19d58e6ca9f7fdd94a335a58aff2a95dfa282acdbb7dc294d2af919d57316d9ba511fafa587898b4484cd2f37ad5c6a4729a12def2ec497374520136847ae022993e9f08763ee5cda695","K61yJ8ga7c5yeJZRyQwwuMdQW7tVXhKXfvx%2BoBwe6RJBwatjRrWHN%2FWAlyWZUT0K0Yz5TgGeH28f4fpQ9711t1YqpJ7baIu6GwcTekMeI4cWDR33erRSHQ7ZOFeu9LsXCrhAm2FdOdydo%2BLqF42XhCERqqOV7BGFn7D9ke4WKeMwRWvF6pGEdluVKRyxoh2Q63aHG3ixcUrrPdtdUQOrjw%3D%3D&encSecKey=5e9df0d003f03903ff5ada8ef6a42973f32af89877a2b34ee8a2cdd24dbb4abedd5d6d49ea79c22aa49aa44a8a73754b251a0a206d2e10e0c3bb5666495dcbd7a2742d124fb33c672cc002a8034aff80cf25b297ebbc8276820e345fd73b12e8d4e7c2264457a18b57ca587f136311a357c0acc45c858e562fe3ee9ddea4d11a","rOZrr3eeeQ21LcFSS5JOvRC1Wo1OdlMxZzfetqdPqHde2TZjhbUN5w0iRGy1VHJvEU2mr48oEAw8Vor5TdCYVTdifa8P8gcSCireRvsUe5RTpIvpDRzV5haW6yItd71uEKN31IwtgbzynOuhTTh1821akO%2FrLyX%2BYsdp47HhYs6aqwH1eqKc1X%2FIRfHMhA09rptXJorsoCnEF20gjkSATg%3D%3D&encSecKey=a3d8f3b2eef7a5c3d6f17a9cd2ab830fd9e0abe73a8c94919301e8eb0b0b35ff3ac21e957368ea88662ae341fdb0753cf8972f44162e1dc0e31e93a39183f03f08118617f9d9dad3edb3eeed46386ccaae4ed4d61759be8d6309cda35a82e2914efa81f910e811bfd2df3cf95abd28cb7eb22be201a985e208ef42178f9bf77f","umSfSXiRCrYxxNcaWyhrAJR%2FC%2F6S6CU50YmC%2BZPzE1nX6zefo879A5jJ53DXCmEhok%2BAu%2BqjePr2txkVUGnpUSgYURSPlKTu4w8SzbG2%2Bg%2BQwmKsum4I7HgUxEbPadImwHjb8g3BHXnGEBYAZ22rOsGts9zVGTuCxtvOPBouxRyEg2yKa2cG5KR%2BDqHP0KBqT7IgJgn8lfni2w2ZLxKGfZKIFKQB9ISvrg14pDzAlJ0%3D&encSecKey=3f19efa8886211d286e0656590831f39d35256f3ec81f6ff60ad51aecd773cde14fe204d60e0ae7181bbc590efcdec62da5d01c61016e03ff2c89e45b4d1ecd68721fade130602860d07af95d4e16f9f2df855c87167d2feb4b339ad3d3b487441b9b6d4a0a0fbbb0999662078bf9ecb58c52129d4dfbcd210f4d4239c31b29f","wUA8LynzQp%2F4mBkTUn3w%2FNeviAtzX7eUr6P1iLlYb9gJWeCWiks71Ee%2FTAVmxhcFDAnU7P3f%2B7rpOjKXxca6EwnHvCxOmgZGdJIOHSFKSFA%3D&encSecKey=54a4d772e2def8514a2528521fb37cdf7ab4de9a91ff911148d043c21ec9fc10f8b3c24a117f576a2320ef62d49f821550f7e24c3e922c552792ee6cef869bb1d8ba67cad51dcf040ee31a853546732a72d49d275969a950504b9522b54a0fd8334d076a3f84daf73f18c89fc085d9d86d029e93b28545d352b618636d7b85d7"];
        foreach($guesswhatsthis as $k=>$v){
            if($k=="twice"){
                for($i=0;
                $i<2;
                $i++){
                    $requestsArray[$i]=$v;
                }
            }
            else{
                $requestsArray[$i+$k]=$v;
            }
        }
        $client=new Client(['verify'=>true]);
        $requests=function($requestsArray){
            $guess_url="https://music.163.com/weapi/creator/user/view/page?csrf_token=" .$this->csrf;
            foreach($requestsArray as $request){
                $headers=['content-type'=>'application/x-www-form-urlencoded','cookie'=>$this->cookie,];
                $post="params=" .$request;
                yield new Request('POST',$guess_url,$headers,$post);
            }
        }
        ;
        $pool=new Pool($client,$requests($requestsArray),['concurrency'=>min(count($requestsArray),10),'fulfilled'=>function($response){
        }
        ,]);
        $promise=$pool->promise();
        $promise->wait();
        sleep(0.5);
        $this->musician_finished_task();
        return resultArray(200,'音乐人任务完成');
    }
    /**
     * 专辑列表
     *
     * @return mixed
     */
    public function musician_album_list():array{
        $list=[];
        $url="https://music.163.com/weapi/nmusician/production/common/artist/album/item/list/get";
        $res=$this->get_curl($url,$this->prepare(null),$this->cookie);
        $arr=json_decode($res['body'],true);
        if($arr['data']['totalCount']){
            $list=$arr['data']['list'];
        }
        return $list;
    }
    /**
     * 专辑
     *
     * @param mixed $id            记录 ID
     *
     * @return mixed
     */
    public function album($id):array{
        $url="https://music.163.com/weapi/v1/album/" .$id;
        $res=$this->get_curl($url,$this->prepare(null),$this->cookie);
        $arr=json_decode($res['body'],true);
        $ids=[];
        foreach($arr['songs']as $k=>$v){
            $ids[]=$v['id'];
        }
        return $ids;
    }
    /**
     * 音乐人签到
     *
     * @return mixed
     */
    public function musician_sign(){
        $url='https://music.163.com/weapi/creator/user/access';
        $res=$this->curl('POST',$url,$this->prepare(null),$this->cookie);
    }
    /**
     * 歌手主页
     *
     * @param mixed $artistId
     *
     * @return mixed
     */
    public function artist_homepage($artistId){
        if($artistId){
            $url='https://music.163.com/weapi/personal/home/page/artist';
            $data=array('artistId'=>$artistId,);
            $resourceId='';
            $res=$this->curl('POST',$url,$this->prepare($data),$this->cookie);
            $arr=json_decode($res['body'],true);
            foreach($arr['data']['blocks']as $block){
                if($block['showType']=='MY_CIRCLE_WITH_MORE'){
                    $creatives=$block['creatives'];
                    foreach($creatives as $creative){
                        $resources=$creative['resources'];
                        foreach($resources as $resource){
                            if($resource['resourceType']=='CIRCLE'){
                                $resourceId=$resource['resourceId'];
                            }
                        }
                    }
                }
            }
            if(!empty($resourceId)){
                $this->circle_get($resourceId);
            }
        }
    }
    /**
     * 圈子
     *
     * @param mixed $circleId
     *
     * @return mixed
     */
    public function circle_get($circleId){
        $url='https://music.163.com/weapi/circle/get';
        $data=array('circleId'=>$circleId);
        $res=$this->curl('POST',$url,$this->prepare($data),$this->cookie);
    }
    /**
     * 观看教学视频
     *
     * @return mixed
     */
    public function watch_teaching_video(){
        $url='https://music.163.com/weapi/nmusician/workbench/creator/watch/college/lesson';
        for($x=0;
        $x<2;
        $x++){
            $res=$this->curl('POST',$url,$this->prepare(null),$this->cookie);
        }
    }
    /**
     * 分享资源
     *
     * @return mixed
     */
    public function share_resource(){
        $API='/api/share/friends/resource';
        $url='https://music.163.com/eapi/share/friends/resource';
        $data=array('type'=>'song','msg'=>'我真想拉起你的手，逃向初晴的天空和田野不畏缩也不回顾。','id'=>$this->config['musician_song_id']??$this->musician_song_id,);
        $res=$this->curl('POST',$url,$this->eapi_prepare($API,$data),$this->cookie,'android');
        $arr=json_decode($res['body'],true);
        $res2=$this->comments_add(null,'我真想拉起你的手，逃向初晴的天空和田野不畏缩也不回顾。',6,$arr['event']['threadId']);
        $arr2=json_decode($res2['body'],true);
        $commentId=$arr2['comment']['commentId'];
        $this->comments_delete(null,$commentId,6,$arr['event']['threadId']);
        $this->event_delete($arr['id']);
    }
    /**
     * 发布评论
     *
     * @param mixed $song_id 
     * @param mixed $content       内容
     * @param mixed $type          平台类型（netease/bilibili/...）
     * @param mixed $threadId
     *
     * @return mixed
     */
    public function comments_add($song_id,$content,$type,$threadId=null){
        $API='/api/v1/resource/comments/add';
        $url='https://music.163.com/eapi/v1/resource/comments/add';
        if($type!=6){
            $threadId=$this->resourceTypeMap[$type]. $song_id;
        }
        $data=array('threadId'=>$threadId,'content'=>$content,);
        return $this->curl("POST",$url,$this->eapi_prepare($API,$data),$this->cookie,'android');
    }
    /**
     * 删除评论
     *
     * @param mixed $song_id  
     * @param mixed $commentId
     * @param mixed $type          平台类型（netease/bilibili/...）
     * @param mixed $threadId 
     *
     * @return mixed
     */
    public function comments_delete($song_id,$commentId,$type,$threadId=null){
        $API='/api/resource/comments/delete';
        $url='https://music.163.com/eapi/resource/comments/delete';
        if($type!=6){
            $threadId=$this->resourceTypeMap[$type]. $song_id;
        }
        $data=array('threadId'=>$threadId,'commentId'=>$commentId,);
        return $this->curl("POST",$url,$this->eapi_prepare($API,$data),$this->cookie);
    }
    /**
     * 删除动态
     *
     * @param mixed $id            记录 ID
     *
     * @return mixed
     */
    public function event_delete($id){
        $API='/api/event/delete';
        $url='https://music.163.com/eapi/event/delete';
        $payload=['id'=>$id];
        $res=$this->curl('POST',$url,$this->eapi_prepare($API,$payload),$this->cookie);
        $arr=json_decode($res['body'],true);
        if($arr['code']==200){
            return resultArray(200,'删除动态成功');
        }
        else{
            return resultArray(201,'删除动态失败');
        }
    }
    /**
     * 音乐人发布评论
     *
     * @param mixed $content       内容
     *
     * @return mixed
     */
    public function musician_publishComment($content='好听'){
        $content='今天是' . date('Y年m月d日'). '，希望你可以开心';
        $song_id=$this->config['musician_song_id']??$this->musician_song_id;
        for($i=0;
        $i<2;
        $i++){
            $res=$this->comments_add($song_id,$content,0);
            $arr=json_decode($res['body'],true);
            if($arr['code']==200){
                $commentId[]=$arr['comment']['commentId'];
            }
            else{
                return resultArray(200,'音乐人任务：发布主创说失败');
            }
        }
        foreach($commentId as $value){
            $this->comments_delete($song_id,$value,0);
        }
        return resultArray(200,'音乐人任务：发布主创说成功，云豆+5');
    }
    /**
     * 发送私信
     *
     * @param mixed $type          平台类型（netease/bilibili/...）
     *
     * @return mixed
     */
    public function musician_sendPrivateMsg($type='text'):array{
        $msg=$this->config['musician_follows_msg']??date('Y年m月d日'). '，希望你可以开心';
        $userIds[]=$this->config['musician_follows_id'];
        $url='https://music.163.com/eapi/msg/private/send';
        $data=array('type'=>$type,'msg'=>$msg,'userIds'=>$userIds);
        $res=$this->curl('POST',$url,$this->eapi_prepare('/api/msg/private/send',$data),$this->cookie);
        $arr=json_decode($res['body'],true);
        if($arr['code']&&$arr['code']==200){
            return resultArray(200,'音乐人任务：回复私信成功，云贝+2');
        }
        else{
            return resultArray(201,'音乐人任务：回复私信失败');
        }
    }
    function shareyourself(){
        $API="/api/music/songshare/share/property";
        $url="https://music.163.com/eapi/v1/user/info";
        $payload=['songId'=>$this->config['musician_song_id']??$this->musician_song_id];
        $data=$this->curl("POST",$url,$this->eapi_prepare($API,$payload),$this->cookie);
    }
    /**
     * 发布 Mlog
     *
     * @return mixed
     */
    public function publishMlog(){
        $songid=$this->get_songid();
        $song_detail=$this->get_songs_detail($songid);
        $song_detail=json_decode($song_detail['body'],true);
        if($song_detail['code']==200&&!empty($song_detail['songs'])){
            $song=$song_detail['songs'][0];
            $songName=$song['name'];
            $artists=$song['ar'];
            if(!isset($artists)){
                $artistName='未知';
            }
            else{
                $artistName=$artists[0]['name'] ?? '未知';
                $pic=$song['al']['picUrl'] ?? '';
            }
            if(!isset($pic)){
                return resultArray(201,'专辑图片获取失败');
            }
            $pic=$pic . '?param=500y500';
            $img=$this->curl('GET',$pic)['body'];
            $filepath=putRuntimeCache('netease',"album_" .$this->userId. ".jpg",$img);
            $token=$this->mlog_nos_token($filepath);
            sleep(0.2);
            $this->upload_file($filepath,$token);
            sleep(0.2);
            $text="分享歌曲：" .$songName. " - " .$artistName;
            $res=$this->mlog_pub($token,500,500,$songid,$songName,$text);
            if($res['code']==200){
                unlink($filepath);
                $this->event_delete($res['data']['event']['id']);
            }
        }
        else{
            return resultArray(0,'歌曲信息获取失败，请检查歌曲ID是否正确');
        }
    }
    /**
     * 获取 NOS 上传令牌
     *
     * @param mixed $filepath
     *
     * @return mixed
     */
    public function mlog_nos_token($filepath){
        $url='https://music.163.com/weapi/nos/token/whalealloc';
        $bizKey=substr(md5(rand()),0,8);
        $pic_md5=md5_file($filepath);
        $data=array('bizKey'=>$bizKey,'filename'=>basename($filepath),'bucket'=>'yyimgs','md5'=>$pic_md5,'type'=>'image','fileSize'=>filesize($filepath));
        $data=$this->curl("POST",$url,$this->prepare($data),$this->cookie);
        $arr=json_decode($data['body'],true);
        return $arr['data'];
    }
    /**
     * 上传文件
     *
     * @param mixed $filepath
     * @param mixed $token         登录 token
     *
     * @return mixed
     */
    public function upload_file($filepath,$token){
        // NOS 上传地址：优先配置 sys.netease_nos_host，默认走网易官方 NOS 域名
        $nosHost = rtrim(config('sys.netease_nos_host') ?: 'https://nosdn.127.net', '/');
        $url=$nosHost . '/' . $token['bucket']. '/' . $token['objectKey']. '?offset=0&complete=true&version=1.0';
        $headers=['x-nos-token'=>$token['token'],'Content-Type'=>'image/jpeg',];
        $client=new Client();
        $body=fread(fopen($filepath,'rb+'),filesize($filepath));
        $request=new Request('POST',$url,$headers,$body);
        $res=$client->sendAsync($request)->wait();
    }
    /**
     * 发布 Mlog
     *
     * @param mixed $token         登录 token
     * @param mixed $height  
     * @param mixed $width   
     * @param mixed $songid  
     * @param mixed $songname
     * @param mixed $text    
     *
     * @return mixed
     */
    public function mlog_pub($token,$height,$width,$songid,$songname,$text){
        $url='https://music.163.com/eapi/mlog/publish/v1';
        $params=array('content'=>array('image'=>array(array('height'=>$height,'width'=>$width,'more'=>false,'nosKey'=>$token['bucket']. '/' . $token['objectKey'],'picKey'=>$token['resourceId'],)),'needAudio'=>false,'song'=>array('endTime'=>0,'name'=>urlencode($songname),'songId'=>$songid,'startTime'=>30000),'text'=>urlencode($text)),'from'=>0,'type'=>1,);
        $data=array('type'=>1,'mlog'=>urldecode(json_encode($params,JSON_UNESCAPED_SLASHES)));
        $ret=$this->curl('POST',$url,$this->eapi_prepare('/api/mlog/publish/v1',$data),$this->cookie);
        $arr=json_decode($ret['body'],true);
        return $arr;
    }
    /**
     * 音乐人已完成任务
     *
     * @return mixed
     */
    public function musician_finished_task(){
        $url="https://music.163.com/weapi/nmusician/workbench/mission/cycle/list";
        $res=$this->curl('POST',$url,$this->prepare(null),$this->cookie);
        $arr=json_decode($res['body'],true);
        $array=[];
        foreach($arr['data']['list']as $key=>$value){
            if($value['status']==20){
                $array[]=$value;
            }
        }
        $url2="https://music.163.com/weapi/nmusician/workbench/mission/stage/list";
        $res=$this->curl('POST',$url2,$this->prepare(null),$this->cookie);
        $arr=json_decode($res['body'],true);
        foreach($arr['data']['list']as $key=>$value){
            foreach($value['userStageTargetList']as $k=>$v){
                if($v['status']==20){
                    $array[]=['userMissionId'=>$v['userMissionId'],'period'=>$value['period']];
                }
            }
        }
        if($array){
            return $this->musician_cloudbean_obtain($array);
        }
        return resultArray(201,'没有待领取的音乐人云豆奖励');
    }
    /**
     * 领取云豆
     *
     * @param mixed $task          任务
     *
     * @return mixed
     */
    public function musician_cloudbean_obtain($task){
        foreach($task as $key=>$value){
            $url="https://music.163.com/weapi/nmusician/workbench/mission/reward/obtain/new";
            $data=array('userMissionId'=>$value['userMissionId'],'period'=>$value['period'],);
            $this->get_curl($url,$this->prepare($data),$this->cookie);
        }
        return resultArray(200,'音乐人云豆奖励领取成功');
    }


    /**
     * 云贝任务列表
     *
     * @return mixed
     */
    public function yunbei_tasks(){
        $API='/api/task/podcast/complete/report';
        $url='https://interface3.music.163.com/eapi/task/podcast/complete/report';
        $taskCode=[648,647,601,624,626,614];
        foreach($taskCode as $v){
            $payload=['taskCode'=>$v,'verifyId'=>1,];
            $res=$this->curl('POST',$url,$this->eapi_prepare($API,$payload),$this->cookie);
        }
    }
    /**
     * 直播任务
     *
     * @return mixed
     */
    public function livetask(){
        $url='https://api.iplay.163.com/eapi/livestream/yunbeitask/finish';
        $payload=['params'=>'12E38EF1DFE720589495317859CDB623079187701E4D631C22632C3B45C84E997D0ED5F693BD25182E19B1E97ABFAE13BC70F216E79018188E1F367A73D78B362DFBD3A09B9B443222FB83569004F208581F43E02E2934195C0587B5A2718671E3039FBA6E44541E07C3F9AD197937356DAF5FE8303DBB0C910AADF63542024005C2463102493D8F122DAB74F03A22C346C7887ED0E1EF5256CF7687ED9A41B5841990B09D8695F0563164068EE629C3046FEF54D650A168D0F89EE9DBB52239864A755F2C417107BA1D49BB5705547603A8197C3D37B8539AB65A2E3C1F9F7B',];
        $res=$this->curl('POST',$url,$payload,$this->cookie);
    }


    /**
     * 取一个用于云贝推歌/发布 Mlog 的歌曲 ID
     *
     * 原版从作者服务器获取，现改为配置项（sys.netease_songid），
     * 未配置则用网易云官方一个公开歌曲 ID 兜底。
     *
     * @return string 歌曲 ID
     */
    private function get_songid()
    {
        return config('sys.netease_songid') ?: '1376142221';
    }
}