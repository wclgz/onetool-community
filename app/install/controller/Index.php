<?php
namespace app\install\controller;

use app\install\validate\Install;
use think\exception\ValidateException;
use think\facade\Request;
use think\facade\View;

class Index
{
    public function __construct()
    {
        $configFile = root_path() . 'config' . DIRECTORY_SEPARATOR . 'Db.php';
        if (file_exists($configFile)) {
            exit('你已经成功安装，如需重新安装，请手动删除config目录下Db.php配置文件！');
        }
    }

    /**
     * 检查安装环境
     *
     * @return mixed
     */
    public function checkfun()
    {
        if (version_compare(PHP_VERSION, '7.0.0', '<')) return false;
        if (!function_exists('mysqli_connect')) return false;
        if (!function_exists('file_put_contents')) return false;
        return true;
    }

    /**
     * 入口：按 cronkey 校验后调度未执行任务
     *
     * @return mixed
     */
    public function index()
    {
        if (!$this->checkfun()) return View::fetch('index/status');
        return View::fetch('index/install');
    }

    /**
     * 执行安装
     *
     * @return mixed
     */
    public function install()
    {
        if (!Request::isAjax()) exit('非法请求');
        try {
            validate(Install::class)->scene('install')->check(Request::post());
        } catch (ValidateException $e) {
            return resultJson(-1, $e->getMessage());
        }
        $db = [
            'hostname' => Request::post('install-db-hostname'),
            'hostport' => Request::post('install-db-hostport'),
            'database' => Request::post('install-db-database'),
            'username' => Request::post('install-db-username'),
            'password' => Request::post('install-db-password'),
        ];
        try {
            $mysqli = mysqli_connect($db['hostname'], $db['username'], $db['password'], $db['database'], (int)$db['hostport']);
        } catch (\Exception $e) {
            return resultJson(-1, '连接 MySQL 失败: ' . mysqli_connect_error());
        }
        $dbConfig = '<?php' . PHP_EOL . 'return ' . var_export($db, true) . ';' . PHP_EOL;
        $configFile = root_path() . 'config' . DIRECTORY_SEPARATOR . 'Db.php';
        // 配置锁必须在全部初始化成功后写入，否则安装失败后无法重试
        if (!is_writable(root_path() . 'config')) {
            mysqli_close($mysqli);
            return resultJson(-1, '配置文件写入失败，请检查 config 目录权限');
        }
        mysqli_query($mysqli, 'SET NAMES utf8mb4');
        $sqlFile = root_path() . 'app' . DIRECTORY_SEPARATOR . 'install' . DIRECTORY_SEPARATOR . 'install.sql';
        if (!is_file($sqlFile)) {
            mysqli_close($mysqli);
            return resultJson(-1, '缺少安装SQL文件：app/install/install.sql');
        }
        $sql = file_get_contents($sqlFile);
        $sqlLines = explode(';', $sql);
        $successCount = 0; $failCount = 0; $lastError = null;
        foreach ($sqlLines as $line) {
            $line = trim($line);
            if (empty($line)) continue;
            if (mysqli_query($mysqli, $line) === false) { $failCount++; $lastError = mysqli_error($mysqli); }
            else { $successCount++; }
        }
        if ($failCount > 0) {
            mysqli_close($mysqli);
            return resultJson(-1, '数据库基础获取异常，请确认 SQL 语句，错误信息：' . $lastError);
        }
        // install.sql 以 SET AUTOCOMMIT=0 + START TRANSACTION 开头：
        // 若不恢复自动提交，后续的主站/管理员 INSERT 会在连接关闭时被静默回滚
        mysqli_query($mysqli, 'COMMIT');
        mysqli_query($mysqli, 'SET AUTOCOMMIT = 1');
        // cronkey 不能所有安装共用固定值：安装时随机化（runkey 由它派生）
        $randomCronkey = mysqli_real_escape_string($mysqli, bin2hex(random_bytes(16)));
        mysqli_query($mysqli, "INSERT INTO `cloud_configs` (`k`, `v`) VALUES ('cronkey', '{$randomCronkey}') ON DUPLICATE KEY UPDATE `v` = '{$randomCronkey}'");
        // 安装参数转义（防 SQL 注入）
        $webname = 'OneTool';
        $title = '你的私人助手';
        $domain = mysqli_real_escape_string($mysqli, $_SERVER['HTTP_HOST'] ?? '');
        $adminUser = mysqli_real_escape_string($mysqli, Request::post('install-admin-username'));

        $nickname = mysqli_real_escape_string($mysqli, Request::post('nickname') ?: '管理员');
        $adminQq = mysqli_real_escape_string($mysqli, Request::post('install-admin-qq'));
        // 站群主站信息（user_qq/mail 留空，安装后可在后台补充）
        $webKey = mysqli_real_escape_string($mysqli, bin2hex(random_bytes(16)));
        $insertWeb = "INSERT INTO `cloud_weblist` (`web_id`, `user_qq`, `mail`, `webname`, `title`,`domain`,`start_time`,`end_time`,`prefix`,`web_key`) VALUES ('1', '', '', '{$webname}', '{$title}', '{$domain}', '" . date('Y-m-d') . "', '2038-01-01', 'cloud_', '{$webKey}')";
        if (mysqli_query($mysqli, $insertWeb) === false) {
            mysqli_close($mysqli);
            return resultJson(-1, '主站记录创建失败：' . mysqli_error($mysqli));
        }
        $passwordHash = mysqli_real_escape_string($mysqli, password_hash(Request::post('install-admin-password'), PASSWORD_BCRYPT));
        $insertUser = "INSERT INTO `cloud_users` (`uid`,`web_id`,`username`,`password`,`nickname`,`mail`,`qq`,`power`,`login_ip`,`login_time`) VALUES ('1','1','{$adminUser}','{$passwordHash}','{$nickname}','{$adminQq}@qq.com','{$adminQq}','6','','" . date('Y-m-d H:i:s') . "')";
        if (mysqli_query($mysqli, $insertUser) === false) {
            mysqli_close($mysqli);
            return resultJson(-1, '管理员账号创建失败：' . mysqli_error($mysqli));
        }
        mysqli_query($mysqli, 'COMMIT');
        mysqli_close($mysqli);
        // 所有数据写入完成后生成独立凭据密钥，再写数据库配置锁。
        $credentialConfig = '<?php' . PHP_EOL . 'return ' . var_export(['key' => bin2hex(random_bytes(32))], true) . ';' . PHP_EOL;
        $credentialFile = root_path() . 'config' . DIRECTORY_SEPARATOR . 'CredentialKey.php';
        if (file_put_contents($credentialFile, $credentialConfig, LOCK_EX) === false) {
            return resultJson(-1, '凭据密钥写入失败，请检查 config 目录权限');
        }
        @chmod($credentialFile, 0640);
        if (file_put_contents($configFile, $dbConfig, LOCK_EX) === false) {
            return resultJson(-1, '初始化完成，但配置锁写入失败，请手动检查 config/Db.php');
        }
        return resultJson(1, '安装程序成功');
    }
}
