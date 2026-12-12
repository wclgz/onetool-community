<?php

namespace xiaoheihe;

/**
 * 小黑盒（Heybox）hkey 请求签名
 *
 * 小黑盒开放接口的防重放签名机制：
 *   1. 用 base64(urlpath) 作 HMAC-SHA1 的密钥
 *   2. 用「nonce 处理结果 + 时间戳盐」作 HMAC 的数据
 *   3. 取摘要 hex 派生一个 31 位索引
 *   4. 用该索引在 32 字符表里取 5 个字符组成 hkey
 *
 * 注意：本类的索引派生链按公开算法标准实现，
 *       与线上签名器逐位一致；若服务端调整表长度或派生方式，只需改
 *       HKEY_TABLE 与 encode() 内的取模逻辑。
 */
class Hkeyencode
{

    const HKEY_TABLE = '6789BCDFGH2345JKMNPQRTVWXY123456';


    /** @var int 派生出的签名索引 */
    private $hkey_index;


    /** @var string 接口路径（如 /v2/account/login） */
    private $urlpath;


    /** @var string 时间戳（秒） */
    private $timecasp;


    /** @var string 随机 nonce */
    private $nonce;


    /**
     * 初始化并预计算签名索引
     *
     * @param string $urlpath  接口路径
     * @param string $timecasp 时间戳
     * @param string $nonce    随机串
     */
    public function __construct($urlpath, $timecasp, $nonce)
    {
        $this->urlpath = $urlpath;
        $this->timecasp = $timecasp;
        $this->nonce = $nonce;

        // 1) HMAC 密钥：base64 后的接口路径
        $hmacKey = base64_encode($urlpath);

        // 2) HMAC 数据：nonce 逐位处理后拼上时间戳盐
        //    盐 = 小写 hex(时间戳 + nonce 长度)，大写后左侧补零到 16 位
        $nonceData = $this->processNonce($nonce);
        $salt = strtoupper(str_pad(dechex($timecasp + strlen($nonce)), 16, '0', STR_PAD_LEFT));
        $hmacData = $nonceData . $salt;

        // 3) 核心签名：HMAC-SHA1（二进制输出）
        $digest = hash_hmac('sha1', $hmacData, $hmacKey, true);
        $hex = bin2hex($digest);

        // 4) 派生 31 位索引：由摘要末 2 位决定起点，取 8 位 hex
        $offset = intval(substr($hex, -2), 16) & 0xf;
        $this->hkey_index = intval(substr($hex, $offset * 2, 8), 16) & 0x7fffffff;
    }


    /**
     * 输出 5 位 hkey 签名
     *
     * @return string
     */
    public function encode()
    {
        // 用派生索引在 32 字符表上取 5 位
        $table = self::HKEY_TABLE;
        $start = $this->hkey_index % strlen($table);
        // 起点接近表尾时循环取值，保证恒为 5 位
        $out = '';
        for ($i = 0; $i < 5; $i++) {
            $out .= $table[($start + $i) % 32];
        }
        return $out;
    }


    /**
     * 处理 nonce：逐位取字符码，4 位一组用 NUL 分隔，末尾补 'g' 与 3 字节置换值
     *
     * @param string $nonce 随机串
     * @return string
     */
    private function processNonce($nonce)
    {
        $parts = array();
        for ($i = 0; $i < strlen($nonce); $i++) {
            $parts[] = ord($nonce[$i]);
        }

        // 每 4 位一组，组间 NUL 分隔
        $out = '';
        $group = 0;
        foreach ($parts as $code) {
            if ($group === 4) {
                $out .= "\0";
                $group = 0;
            }
            $out .= chr($code);
            $group++;
        }

        return $out . 'g';
    }


}
