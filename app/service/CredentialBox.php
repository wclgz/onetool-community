<?php

namespace app\service;

/**
 * 第三方账号敏感字段加密。
 * 密钥由安装器生成到 config/CredentialKey.php（该文件不纳入 Git）。
 */
class CredentialBox
{
    private const PREFIX = 'enc:v1:';
    private const FIELDS = [
        'password', 'pwd', 'bduss', 'ptoken', 'stoken', 'token', 'access_key',
        'mid_md5', 'csrf', 'musicu', 'login_token', 'app_token', 'pkey',
        'ltoken', 'cookie_token', 'stoken2', 'skey', 'qzone_pskey', 'kg_pskey',
        'v_pskey', 'ti_pskey', 'P00001', 'P00003', 'P00004', 'P00007', 'P00010',
        'P01010', 'P00PRU', 'cookie', 'login_ticket', 'stuid',
    ];

    public static function encryptFields($data)
    {
        if (!is_array($data)) return $data;
        $key = self::key();
        foreach (self::FIELDS as $field) {
            if (isset($data[$field]) && is_string($data[$field]) && $data[$field] !== '' && !self::isEncrypted($data[$field])) {
                $data[$field] = self::encrypt($data[$field], $key);
            }
        }
        return $data;
    }

    public static function decryptFields($data)
    {
        if (!is_array($data)) return [];
        // 历史明文数据仅允许读取；下一次账号更新将自动迁移为密文。
        $key = self::key();
        foreach (self::FIELDS as $field) {
            if (isset($data[$field]) && is_string($data[$field]) && self::isEncrypted($data[$field])) {
                $plain = self::decrypt($data[$field], $key);
                if ($plain === '') throw new \RuntimeException('凭据解密失败，请检查密钥配置');
                $data[$field] = $plain;
            }
        }
        return $data;
    }

    public static function unserializeAccount($serialized)
    {
        $data = @unserialize((string)$serialized, ['allowed_classes' => false]);
        return is_array($data) ? self::decryptFields($data) : [];
    }

    public static function encryptJson($data)
    {
        return json_encode(self::encryptFields($data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function decryptJson($json)
    {
        $data = json_decode((string)$json, true);
        if (!is_array($data)) throw new \RuntimeException('订单凭据格式错误');
        return self::decryptFields($data);
    }

    public static function isConfigured()
    {
        return self::key() !== '';
    }

    private static function key()
    {
        static $key = null;
        if ($key !== null) return $key;
        $file = root_path() . 'config/CredentialKey.php';
        if (!is_file($file)) {
            // 安装器只在安装阶段允许启动；禁止业务运行时无密钥写凭据。
            if (app()->http->getName() === 'install') return $key = '';
            throw new \RuntimeException('缺少凭据密钥，请完成安装或配置 config/CredentialKey.php');
        }
        $config = include $file;
        $key = is_array($config) ? trim((string)($config['key'] ?? '')) : '';
        if (strlen($key) < 32) throw new \RuntimeException('凭据密钥长度不足');
        return $key;
    }

    private static function isEncrypted($value)
    {
        return strncmp($value, self::PREFIX, strlen(self::PREFIX)) === 0;
    }

    private static function encrypt($plain, $key)
    {
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', hash('sha256', $key, true), OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        if ($cipher === false) throw new \RuntimeException('凭据加密失败');
        return self::PREFIX . base64_encode($iv . $tag . $cipher);
    }

    private static function decrypt($value, $key)
    {
        $raw = base64_decode(substr($value, strlen(self::PREFIX)), true);
        if ($raw === false || strlen($raw) < 28) return '';
        return openssl_decrypt(substr($raw, 28), 'aes-256-gcm', hash('sha256', $key, true), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16)) ?: '';
    }
}
