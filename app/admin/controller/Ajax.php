<?php

namespace app\admin\controller;

use app\admin\model\Accounts;
use app\admin\model\Jobs;
use app\admin\model\Notice;
use app\admin\model\Order;
use app\admin\model\Tasks;
use app\admin\model\Weblist;
use app\admin\validate\Notices as NoticesValidate;
use app\admin\validate\Tasks as TasksValidate;
use app\admin\validate\Weblist as WeblistValidate;
use app\admin\validate\Users as UsersValidate;
use app\api\controller\User;
use app\index\controller\Common;
use app\index\model\Kms;
use app\index\model\Users;
use app\index\model\TaskLogs;
use think\exception\ValidateException;
use think\facade\Db;
use think\facade\Request;
use think\facade\Session;
use think\facade\View;
use ZipArchive;

/**
 * 后台 AJAX 控制器
 *
 * 覆盖后台各模块的异步接口：
 *   update()    在线升级（下载更新包 → 解压 → 执行 SQL）
 *   zipExtract  解压 ZIP 包
 *   set()       站点设置（改表前缀 / 邮件测试 / 清缓存）
 *   pay()       订单查询
 *   task()      任务增删改查
 *   data()      用户/卡密/公告/站点/账号的增删改查
 *   clearLogs  清理任务日志
 *
 * 权限：全部方法受 CheckLoginUser + CheckUserPower + CheckAjaxRequest 中间件保护。
 */
class Ajax extends Common{
protected $middleware = [
        "app\middleware\CheckLoginUser",
        "app\middleware\CheckUserPower",
        "app\middleware\CheckAjaxRequest",
    ];public static function update(){
        // 仅主站可操作
        if(WEB_ID!=1){
            View::assign(['msg'=>'非法请求','url'=>'/index/console']);
            exit(View::fetch('common/alert'));
        }
        // 本地上传更新包（不再支持远程 URL，防止被诱导拉取任意文件）
        $file = request()->file('file');
        if(!$file){
            return resultJson(-1,'请选择更新包文件（update.zip）');
        }
        if (strtolower((string)$file->extension()) !== 'zip' || $file->getSize() <= 0 || $file->getSize() > 32 * 1024 * 1024) {
            return resultJson(-1,'更新包必须为不超过 32 MiB 的 ZIP 文件');
        }
        $stage = runtime_path() . 'update';
        if(!is_dir($stage)) mkdir($stage, 0750, true);
        $zipPath = $stage . DIRECTORY_SEPARATOR . 'update.zip';
        // 保存上传文件
        try{
            $file->move(dirname($zipPath), basename($zipPath));
        }catch(\Exception $e){
            return resultJson(-1,'上传失败：'.$e->getMessage());
        }
        if(!file_exists($zipPath)){
            return resultJson(-1,'更新包保存失败');
        }
        // 仅解压到 runtime/update/ 专用目录，不能直接覆盖线上代码
        if((new Ajax)->zipExtract($zipPath,$stage)==true){
            // 更新包不得通过 Web 自动执行 SQL；请人工审阅并离线执行数据库迁移
            @unlink($zipPath);
            return resultJson(1,'系统更新成功');
        }
        if(file_exists($zipPath)) @unlink($zipPath);
        return resultJson(-1,'无法解压更新包文件');
    }
    /**
     * zipExtract 操作
     *
     * @param mixed $src           源文件
     * @param mixed $dest          目标目录
     *
     * @return mixed
     */
    public function zipExtract($src, $dest)
    {
        // 解压是高危操作，仅主站管理员可调用
        if (WEB_ID != 1) {
            return false;
        }
        $zip = new \ZipArchive();
        if ($zip->open($src) !== true) {
            return false;
        }
        $realDest = realpath($dest);
        if (!$realDest) {
            $zip->close();
            return false;
        }
        if ($zip->numFiles > 2000) { $zip->close(); return false; }
        $totalSize = 0;
        // 逐条目拒绝越界/绝对路径/符号链接，防止 Zip Slip
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = $stat['name'] ?? '';
            $totalSize += (int)($stat['size'] ?? 0);
            if ($totalSize > 128 * 1024 * 1024 || $name === '' || str_contains($name, '..') || str_starts_with($name, '/') || preg_match('#^[A-Za-z]:[\\\\/]#', $name)) {
                $zip->close();
                return false;
            }
            if (isset($stat['external_attributes']) && ($stat['external_attributes'] >> 16 & 0xF000) === 0xA000) {
                $zip->close();
                return false;
            }
        }
        $ok = $zip->extractTo($realDest);
        $zip->close();
        return $ok;
    }
    public function set($act=null){
        switch($act){
        case 'info':$data=Request::post();if(Weblist::updateByWebid(Session::get('user.web_id'),$data)){
return resultJson(2,'信息修改成功');
}
break;case 'config':$data=Request::post();$site=Weblist::where('web_id',Session::get('user.web_id'))->find();
                if(!$site || !preg_match('/^[a-zA-Z0-9_]+$/', $site['prefix'])){
                    return resultJson(0,'站点配置异常，表前缀不合法');
                }
                foreach($data as $key=>$value){
                    // 分站配置写入（参数绑定防注入；表前缀已校验为安全字符）
                    Db::execute('INSERT INTO `' . $site['prefix'] . 'configs` (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = ?', [$key, $value, $value]);
                }
return resultJson(2,'配置保存成功');break;case 'testSendMail':$data=Request::post();$mail =$data['mail_name'] ?? '';if(!config('sys.mail_smtp')||!config('sys.mail_port')||!config('sys.mail_name')||!config('sys.mail_pwd')){
return resultJson(1,'请先配置好邮箱信息，再测试发信');
}
elseif(!check_mail($mail)){
return resultJson(1,'邮箱格式不正确');
}
else{
send_mail($mail,config('web.webname'). '- 测试发信','当你收到这封邮件，证明您的邮箱配置已成功。');return resultJson(2,'您的邮箱：' . $mail . '将会收到一份邮件。<br>如果没有收到邮件就是配置失败了，请仔细检查您的配置信息再试！');
}
break;case 'template_start':$site=Weblist::where('web_id',Session::get('user.web_id'))->find();if(!$site){return resultJson(0,'站点不存在');}$prefix=$site['prefix'];if(!preg_match('/^[a-zA-Z0-9]+_$/',$prefix)){return resultJson(0,'站点配置异常');}foreach(['index_template'=>'default','login_template'=>'default'] as $key=>$value){Db::execute('INSERT INTO `'.$prefix.'configs` (k,v) VALUES (?,?) ON DUPLICATE KEY UPDATE v=?',[$key,$value,$value]);}return resultJson(1,'已恢复默认模板，未删除任何模板文件');break;
}
}
    /**
     * pay 操作
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
public function pay($act=null){
        switch($act){
        case 'order':return json(Order::getOrderList() ?: array());break;
}
}
    /**
     * task 操作
     *
     * @param mixed $act           动作
     *
     * @return mixed
     */
public function task($act=null){
        // 任务表为全局配置，仅主站管理员可管理（防止分站站长删改全局任务）
        if(WEB_ID != 1){
            return resultJson(0,'仅主站管理员可管理任务');
        }
        switch($act){
        case 'add':$updateUrl8=new Tasks();$updateUrl9=Request::post();try{
validate(TasksValidate::class)->scene('add')->check($updateUrl9);
}
catch(ValidateException $zipPath0){
return resultJson(-1,$zipPath0->getMessage());
}
if($updateUrl8->addTask($updateUrl9)){
return resultJson(1,'添加成功');
}
else{
return resultJson(0,'添加失败');
}
break;case 'list':$updateUrl8=new Tasks();return $updateUrl8->getAllTask();break;case 'getInfo':$updateUrl8=new Tasks();$updateUrl9=Request::post();return $updateUrl8->getById((int)($updateUrl9['id'] ?? 0));break;case 'set':switch($act){
        default:$updateUrl8=new Tasks();$zipPath1=new Jobs();$updateUrl9=Request::post();
                // 只允许更新白名单字段，防止批量写入任意列
                $taskData = array(
                    'name' => trim((string)($updateUrl9['name'] ?? '')),
                    'describe' => trim((string)($updateUrl9['describe'] ?? '')),
                    'icon' => trim((string)($updateUrl9['icon'] ?? '')),
                    'vip' => (int)($updateUrl9['vip'] ?? 0),
                    'state' => (int)($updateUrl9['state'] ?? 1),
                    'order' => (int)($updateUrl9['order'] ?? 0),
                );
                // 名称与描述必填：空值会让任务在用户端显示为空白项
                if ($taskData['name'] === '' || $taskData['describe'] === '') {
                    return resultJson(0, '任务名称与描述不能为空');
                }
                if (mb_strlen($taskData['name'], 'UTF-8') > 20 || mb_strlen($taskData['describe'], 'UTF-8') > 60) {
                    return resultJson(0, '任务名称或描述长度超出限制');
                }
                $updateUrl8->where('id','=',(int)($updateUrl9['id'] ?? 0))->update($taskData);
                $zipPath1=$zipPath1->getJobs($updateUrl9['type'] ?? '', $updateUrl9['execute_name'] ?? '');foreach($zipPath1 as $zipPath2){
$zipPath3=Users::findByUid($zipPath2['uid']);$zipPath4=empty($zipPath3['vip_start'])&&$updateUrl9['vip']==1?0:$updateUrl9['state'];$zipPath2->save(['state'=>$zipPath4,]);
}
return resultJson(1,'保存成功');break;
}
break;case 'delete':$updateUrl8=new Tasks();$zipPath5=(int)Request::post('id');if($updateUrl8->where('id','=',$zipPath5)->delete()){
return resultJson(1,'删除任务成功');
}
else{
return resultJson(0,'删除任务失败');
}
break;
}
}
    /**
     * data 操作
     *
     * @param mixed $act           动作
     * @param mixed $do            任务执行名
     *
     * @return mixed
     */
public function data($act=null,$do=null){
        switch($act){
        case 'list':switch($do){
        // 统一返回 JSON：请求是表单编码时框架会按 html 处理数组导致 500
        case 'users':return json(Users::getUserList() ?: array());break;
        case 'kms':return json(Kms::getKmList() ?: array());break;
        case 'notices':return json(Notice::getNoticeList() ?: array());break;
        case 'accounts':
            if(WEB_ID==1){
                return json(Accounts::getAllAccountList() ?: array());
            }
            else{
                return json(Accounts::getAccountList() ?: array());
            }
        break;
        case 'sites':return json(Weblist::getSitesList() ?: array());break;
        case 'orders':return json(Order::getOrderList() ?: array());break;
}
break;case 'add':switch($do){
        case 'km':$post =Request::post();switch($post['type'] ?? ''){
        case 'vip':case 'quota':case 'agent':try{
validate(\app\index\validate\Kms::class)->scene('add')->check($post);
}
catch(ValidateException $e){
return resultJson(-1, $e->getMessage());
}
return Kms::admin_add($post);break;
                default:
                    return resultJson(0,'参数错误');
}
break;case 'notice':$post =Request::post();if(($post['type'] ?? '')==3&&WEB_ID!=1){
return resultJson(1,'添加失败');
}
try{
validate(NoticesValidate::class)->scene('add')->check($post);
}
catch(ValidateException $e){
return resultJson(-1, $e->getMessage());
}
return Notice::add($post);break;case 'site':if(WEB_ID!=1){ return resultJson(0,'仅主站可创建分站'); }
                $post =Request::post();try{
validate(WeblistValidate::class)->scene('add')->check($post);
}
catch(ValidateException $e){
return resultJson(-1, $e->getMessage());
}
return Weblist::add($post);break;
}
break;case 'delete':switch($do){
        case 'user':$id =Request::post('id');if($id == 1){
return resultJson(1,'不能删除管理员');
}
if(Users::delByUid($id)){
Accounts::delByUserid($id);Jobs::delByUserid($id);return resultJson(1,'删除成功');
}
else{
return resultJson(1,'删除失败');
}
break;case 'km':$id =Request::post('id');if(Kms::delByid($id)){
return resultJson(1,'删除成功');
}
else{
return resultJson(1,'删除失败');
}
break;case 'usedkm':if(Kms::AdminDelUse()){
return resultJson(1,'清空已使用卡密成功');
}
else{
return resultJson(1,'没有可清空的卡密');
}
break;case 'noUsedkm':if(Kms::AdminDelNotUse()){
return resultJson(1,'清空未使用卡密成功');
}
else{
return resultJson(1,'没有可清空的卡密');
}
break;case 'notice':$id =Request::post('id');if(Notice::delByid($id)){
return resultJson(1,'删除成功');
}
else{
return resultJson(1,'删除失败');
}
break;case 'site':if(WEB_ID==1){
$id =Request::post('id');$site =Weblist::findByWebid($id);
// 站点不存在/前缀不合法时拒绝，避免 DROP 到错误表
if(!$site || !preg_match('/^[a-zA-Z0-9_]+$/', $site['prefix'] ?? '')){
return resultJson(0,'站点不存在或前缀不合法');
}
$dropSql ='DROP TABLE IF EXISTS `' . $site['prefix']. 'configs`';Db::execute($dropSql);Users::updateByUid($site['user_id'],['power'=>null]);Accounts::delBySiteid($id);Jobs::delBySiteid($id);Users::delBySiteid($id);Weblist::delByid($id);return resultJson(1,'删除成功');
}
break;case 'account':$id =Request::post('id');
// 先按主键取账号，再用其 user_id 清任务与日志
$account = \app\index\model\Accounts::where('id','=',$id)->where('zid','=',WEB_ID)->find();
if(!$account){ return resultJson(0,'账号不存在'); }
Accounts::where('id','=',$id)->where('zid','=',WEB_ID)->delete();Jobs::delByid($account['user_id']);TaskLogs::deleteLogsById($account['user_id']);return resultJson(1,'删除成功');break;
}
break;case 'set':switch($do){
        case 'user':$post =Request::post();if(!Users::where(['uid'=>$post['id'] ?? '','web_id'=>WEB_ID])->find()){
return resultJson(-1,'不存在该数据');
}
        $update = array();
if(!empty($post['password'])){
try{
validate(UsersValidate::class)->scene('edit')->check($post);
}
catch(ValidateException $e){
return resultJson(-1, $e->getMessage());
}
$update['password']=password_hash($post['password'] ?? '', PASSWORD_BCRYPT);
}
if(($post['vip_start'] ?? '')==''){
$update['vip_start']=NULL;
}
else{
$update['vip_start']=$post['vip_start'] ?? '';
}
if(($post['vip_end'] ?? '')==''){
$update['vip_end']=NULL;
}
else{
$update['vip_end']=$post['vip_end'] ?? '';
}
$update['agent']=(int)($post['agent'] ?? 1);
if(($post['id'] ?? 0)==1){
$update['state']=1;
}
else{
$update['state']=(int)($post['state'] ?? 1);
}
$update['money']=(float)($post['money'] ?? 0);$update['quota']=(int)($post['quota'] ?? 0);$update['qq']=$post['qq'] ?? '';$update['mail']=$post['mail'] ?? '';if(Users::where(['uid'=>$post['id'],'web_id'=>WEB_ID])->update($update)){
return resultJson(1,'编辑用户成功');
}
else{
return resultJson(1,'编辑失败，无修改');
}
break;case 'notice':$id =Request::post('id');$post =Request::post();if(Notice::updateByid($id, $post)){
return resultJson(1,'修改成功');
}
break;case 'site':if(WEB_ID==1){
$id =Request::post('web_id');if($id == 1){
return resultJson(1,'无法操作');
}
$post =Request::post();if(Weblist::updateByWebid($id, $post)){
return resultJson(1,'修改成功');
}
}
break;case 'syncSite':if(WEB_ID==1){
$webId =Request::post('web_id');$accounts =Accounts::where('zid','=',$webId)->select();foreach($accounts as $account){
Jobs::where('user_id','=',$account['user_id'])->update(['zid'=>$webId]);
}
return resultJson(1,'更新数据成功');
}
break;
}
break;case 'info':switch($do){
        case 'user':$userModel =new Users();$post =Request::post();$row =$userModel->withoutField('password,token,sid')->where(['uid'=>$post['id'] ?? '','web_id'=>WEB_ID])->find();if(!$row){
return resultJson(-1,'不存在该数据');
}
return $row->hidden(['password','token','sid']);break;case 'notice':$noticeModel =new Notice();$post =Request::post();$row =$noticeModel->where(['id'=>$post['id'] ?? '','zid'=>WEB_ID])->find();if(!$row){
return resultJson(-1,'不存在该数据');
}
return $row;break;case 'site_notice':$noticeModel =new Notice();$post =Request::post();$row =$noticeModel->where(['id'=>$post['id'] ?? '','type'=>3,'zid'=>WEB_ID])->find();if(!$row){
return resultJson(-1,'不存在该数据');
}
return $row;break;case 'site':if(WEB_ID==1){
$siteModel =new Weblist();$post =Request::post();$row =$siteModel->findByWebid($post['id'] ?? '');if(!$row){
return resultJson(-1,'不存在该数据');
}
return $row;
}
else{
return resultJson(-1,'非主站无权操作分站');
}
break;
}
break;
}
}
    /**
     * clearLogs 操作
     *
     * @return mixed
     */
public function clearLogs(){
        if(WEB_ID != 1) return resultJson(0,'仅主站可清理全局日志');
$limit =(int)Request::post('limit');
// 限制单次清理量，防止误操作清空全表
if($limit<=0 || $limit>10000){ return resultJson(0,'清理数量必须在 1-10000 之间'); }
TaskLogs::order('addtime','asc')->limit($limit)->select()->delete();return resultJson(1,'成功清理' . $limit . '条日志');
}
}