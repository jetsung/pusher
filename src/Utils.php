<?php declare(strict_types=1);

/*
 * This file is part of Pusher.
 *
 * (c) Jetsung Chan <jetsungchan@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Pusher;

use InvalidArgumentException;

class Utils
{
    // 协议前缀 -> 安全模式
    private const SCHEME_SECURITY = [
        'smtp' => 'opportunistic',
        'smtps' => 'ssl',
        'smtp+starttls' => 'starttls',
    ];

    // 无协议前缀时，端口 -> 安全模式
    private const PORT_SECURITY = [465 => 'ssl', 587 => 'starttls'];

    // 安全模式 -> 默认端口
    private const DEFAULT_PORTS = ['ssl' => 465, 'starttls' => 587, 'opportunistic' => 25];

    // 主机名：各标签由字母、数字、下划线或连字符组成
    private const HOSTNAME_PATTERN = '/^[\w-]+(\.[\w-]+)*$/';

    // 邮件地址：用户名不含空白与地址中的分隔符，域名的各标签由字母、数字、下划线或连字符组成
    public const EMAIL_ADDRESS_PATTERN = '/^[^\s<>@,;:"\[\]()\\\\]+@[\w-]+(\.[\w-]+)*$/';

    // 收件人分隔符：空白、逗号、分号
    private const RECIPIENT_SEPARATORS = '/[\s,;]+/';

    /**
     * 钉钉 签名
     */
    public static function generateSign(string $secret, int $timestamp): string
    {
        $stringToSign = sprintf("%s\n%s", $timestamp, $secret);
        $signData = hash_hmac('sha256', $stringToSign, $secret, true);

        return urlencode(base64_encode($signData));
    }

    /**
     * 飞书 Lark 签名
     */
    public static function generateSign2(string $secret, int $timestamp): string
    {
        $stringToSign = sprintf("%s\n%s", $timestamp, $secret);
        $signData = hash_hmac('sha256', '', $stringToSign, true);

        return base64_encode($signData);
    }

    public static function strToArray(string $message): array
    {
        return json_decode($message, true);
    }

    public static function xmlToArray(string $message): array
    {
        $xmlObj = simplexml_load_string($message);

        return json_decode(json_encode($xmlObj), true);
    }

    /**
     * 解析 SMTP 服务器地址，返回 [host, port, security]。
     *
     * 协议前缀：smtp://（opportunistic）、smtps://（SSL）、smtp+starttls://（STARTTLS）；
     * 无前缀时按端口推断安全模式（465→ssl、587→starttls、其他→opportunistic）。
     *
     * @return array{host: string, port: int, security: string}
     */
    public static function parseSmtpServer(string $base_url): array
    {
        $base_url = trim($base_url);
        $security = null;

        $pos = stripos($base_url, '://');
        if ($pos !== false) {
            $scheme = strtolower(substr($base_url, 0, $pos));
            $remainder = substr($base_url, $pos + 3);
            $security = self::SCHEME_SECURITY[$scheme] ?? null;
            if ($security === null) {
                throw new InvalidArgumentException(sprintf('[email] 不支持的服务器地址协议 %s, 可用: smtp, smtps, smtp+starttls', $scheme));
            }
        } else {
            $remainder = $base_url;
        }

        $parts = parse_url('//' . $remainder);
        if ($parts === false || !isset($parts['host'])) {
            throw new InvalidArgumentException('[email] 服务器地址缺少主机名或端口无效');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException('[email] 服务器地址不能内嵌用户名或密码, 请改用认证参数提供');
        }

        $host = $parts['host'];
        if (preg_match(self::HOSTNAME_PATTERN, $host) !== 1) {
            throw new InvalidArgumentException(sprintf('[email] 服务器地址中的主机名无效: %s', $host));
        }

        $port = $parts['port'] ?? null;
        if ($port !== null && ($port < 1 || $port > 65535)) {
            throw new InvalidArgumentException('[email] 服务器地址中的端口无效');
        }

        if ($port === null) {
            $port = self::DEFAULT_PORTS[$security ?? 'opportunistic'];
        } elseif ($security === null) {
            $security = self::PORT_SECURITY[$port] ?? 'opportunistic';
        }

        return ['host' => $host, 'port' => $port, 'security' => $security ?? 'opportunistic'];
    }

    /**
     * 把字符串或数组形式的收件人解析为地址列表（按空白、逗号、分号拆分，逐个校验格式）。
     *
     * @return string[]
     */
    public static function parseEmailRecipients(string|array $value): array
    {
        $pieces = is_string($value) ? [$value] : array_values($value);

        $addresses = [];
        foreach ($pieces as $piece) {
            $split = preg_split(self::RECIPIENT_SEPARATORS, (string) $piece, -1, PREG_SPLIT_NO_EMPTY);
            foreach ($split ?: [] as $address) {
                $addresses[] = $address;
            }
        }

        if ($addresses === []) {
            throw new InvalidArgumentException('[email] to 中没有可用的收件人');
        }

        foreach ($addresses as $address) {
            if (preg_match(self::EMAIL_ADDRESS_PATTERN, $address) !== 1) {
                throw new InvalidArgumentException(sprintf('[email] to 中含有非邮件地址的片段: %s', $address));
            }
        }

        return $addresses;
    }
}
