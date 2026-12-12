<?php

namespace app\service;

use app\index\model\Jobs;

/** 一次性、短期、绑定站点和任务的调度令牌。 */
class CronDispatch
{
    public static function issue($userId, $do)
    {
        $job = Jobs::where('user_id', '=', $userId)->where('do', '=', $do)->where('zid', '=', WEB_ID)->find();
        if (!$job) return false;
        $token = bin2hex(random_bytes(24));
        $dir = runtime_path() . 'cron_tokens';
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) return false;
        $payload = ['user_id' => (string)$userId, 'do' => (string)$do, 'zid' => (int)$job['zid'], 'expires' => time() + 120];
        if (file_put_contents($dir . '/' . $token . '.json', json_encode($payload), LOCK_EX) === false) return false;
        @chmod($dir . '/' . $token . '.json', 0600);
        return $token;
    }

    public static function consume($token, $userId, $do)
    {
        if (!is_string($token) || !preg_match('/^[a-f0-9]{48}$/', $token)) return false;
        $file = runtime_path() . 'cron_tokens/' . $token . '.json';
        // rename 是原子操作：只有一个进程能把令牌变成自己的消费文件。
        $consuming = $file . '.' . getmypid() . '. consuming';
        if (!@rename($file, $consuming)) return false;
        $payload = json_decode((string)file_get_contents($consuming), true);
        @unlink($consuming);
        if (!is_array($payload) || (int)($payload['expires'] ?? 0) < time()) return false;
        return hash_equals((string)$payload['user_id'], (string)$userId)
            && hash_equals((string)$payload['do'], (string)$do)
            && (int)$payload['zid'] === (int)WEB_ID;
    }

    public static function url($userId, $do, $platform)
    {
        $token = self::issue($userId, $do);
        if (!$token) return false;
        return get_Domain() . '/cron/' . rawurlencode($platform) . '/' . rawurlencode($do)
            . '?user_id=' . rawurlencode((string)$userId) . '&token=' . $token;
    }
}
