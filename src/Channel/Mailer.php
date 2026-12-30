<?php declare(strict_types=1);

/*
 * This file is part of Pusher.
 *
 * (c) Jetsung Chan <jetsungchan@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Pusher\Channel;

use Composer\InstalledVersions;
use InvalidArgumentException;
use Pusher\Message;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use Pusher\Utils;

class Mailer extends \Pusher\Channel
{
    public PHPMailer $mail;

    private string $from_name = '';     // 发件人显示名
    private string $from_address = '';  // 发件人地址（SMTP 信封使用）
    private array $to_addresses = [];   // 收件人地址列表

    public function __construct(array $config = [])
    {
        parent::configureDefaults($config);
        $this->mail = new PHPMailer();
        $this->mail->isSMTP(); // Send using SMTP
        $this->setCharSet();

        // SMTP 服务器地址：smtp://host[:port] / smtps:// / smtp+starttls://，无前缀按端口推断
        $base_url = trim((string) ($config['base_url'] ?? ''));
        if ($base_url !== '') {
            $server = Utils::parseSmtpServer($base_url);
            $this->setSMTPHostPort($server['host'], $server['port']);
            $this->setSMTPSecure(match ($server['security']) {
                'ssl' => PHPMailer::ENCRYPTION_SMTPS,
                'starttls' => PHPMailer::ENCRYPTION_STARTTLS,
                default => '',
            });
        }

        // 发件人："昵称 <addr>" 或纯地址；保留显示名，SMTP 信封只使用地址
        $from = trim((string) ($config['from'] ?? ''));
        if ($from !== '') {
            [$name, $address] = $this->splitFromAddress($from);
            if (preg_match(Utils::EMAIL_ADDRESS_PATTERN, $address) !== 1) {
                throw new InvalidArgumentException('[email] from_addr 中无法解析出发件人地址');
            }
            $this->from_name = $name;
            $this->from_address = $address;
            $this->setFrom($address, $name);
        }

        // 收件人：字符串或数组，按空白/逗号/分号拆分并逐个校验
        if (isset($config['to'])) {
            $this->to_addresses = Utils::parseEmailRecipients($config['to']);
            foreach ($this->to_addresses as $address) {
                $this->addAddress($address);
            }
        }

        // 认证：username 与 password 必须成对提供
        $username = (string) ($config['username'] ?? '');
        $password = (string) ($config['password'] ?? '');
        if (($username !== '') !== ($password !== '')) {
            throw new InvalidArgumentException(sprintf('[email] username 与 password 必须成对提供, 缺少 %s', $username === '' ? 'username' : 'password'));
        }
        if ($username !== '') {
            $this->setSMTPUser($username, $password);
        }

        // Message-ID：域名取自发件人地址
        if ($this->from_address !== '') {
            $domain = substr(strrchr($this->from_address, '@'), 1);
            $this->mail->MessageID = sprintf('<%s@%s>', bin2hex(random_bytes(10)), $domain);
        }

        // User-Agent 与自定义额外邮件头
        $version = InstalledVersions::getPrettyVersion('jetsung/pusher') ?? 'unknown';
        $this->mail->addCustomHeader('User-Agent', 'pusher/' . $version);
        foreach ((array) ($config['extra_headers'] ?? []) as $name => $value) {
            $this->mail->addCustomHeader((string) $name, (string) $value);
        }
    }

    // 解析 "昵称 <addr>" 或纯地址形式，返回 [显示名, 地址]
    private function splitFromAddress(string $from): array
    {
        if (preg_match('/^(.*?)\s*<([^<>]+)>\s*$/', $from, $matches) === 1) {
            $name = trim(trim($matches[1], '\'"'));
            $address = trim($matches[2]);
        } else {
            $name = '';
            $address = trim($from);
        }

        return [$name, $address];
    }

    // Enable verbose debug output
    public function setSMTPDebug(bool $debug): self
    {
        $this->mail->SMTPDebug = $debug ? SMTP::DEBUG_SERVER : SMTP::DEBUG_OFF;

        return $this;
    }

    // Enable SMTP authentication
    public function setSMTPAuth(bool $auth): self
    {
        $this->mail->SMTPAuth = $auth;

        return $this;
    }

    // The character set of the message
    public function setCharSet(string $charset = PHPMailer::CHARSET_UTF8): self
    {
        $this->mail->CharSet = $charset;

        return $this;
    }

    // Set the SMTP server and port to send through
    public function setSMTPHostPort(string $host, int $port): self
    {
        $this->mail->Host = $host;
        $this->mail->Port = $port;

        return $this;
    }

    // Set the SMTP server to send through
    public function setSMTPHost(string $host): self
    {
        $this->mail->Host = $host;

        return $this;
    }

    // TCP port to connect to; use 587 if you have set `SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS`
    public function setSMTPPort(int $port = 465): self
    {
        $this->mail->Port = $port;

        return $this;
    }

    // SMTP username, password
    public function setSMTPUser(string $username, string $password): self
    {
        $this->mail->Username = $username;
        $this->mail->Password = $password;

        return $this;
    }

    // SMTP username
    public function setSMTPUsername(string $username): self
    {
        $this->mail->Username = $username;

        return $this;
    }

    // SMTP password
    public function setSMTPPassword(string $password): self
    {
        $this->mail->Password = $password;

        return $this;
    }

    // Enable implicit TLS encryption: ssl, tls
    public function setSMTPSecure(string $secure = PHPMailer::ENCRYPTION_SMTPS): self
    {
        $this->mail->SMTPSecure = $secure;

        return $this;
    }

    public function setFrom(string $address, string $name = '', bool $auto = true): self
    {
        $this->mail->setFrom($address, $name, $auto);

        return $this;
    }

    // Add a recipient
    public function addAddress(string $address, string $name = ''): self
    {
        $this->mail->addAddress($address, $name);

        return $this;
    }

    public function addReplyTo(string $address, string $name = ''): self
    {
        $this->mail->addReplyTo($address, $name);

        return $this;
    }

    public function addCC(string $address, string $name = ''): self
    {
        $this->mail->addCC($address, $name);

        return $this;
    }

    public function addBCC(string $address, string $name = ''): self
    {
        $this->mail->addBCC($address, $name);

        return $this;
    }

    public function isHTML(bool $html = true): self
    {
        $this->mail->isHTML($html);

        return $this;
    }

    // 构建邮件消息：主题/正文/AltBody/传输编码（不发送，供测试与发送共用）
    public function buildMessage(Message $message): void
    {
        $postData = $message->getParams();
        $this->mail->Subject = $postData['subject'];
        $this->mail->Body = $postData['body'];

        // 传输编码：纯 ASCII 用 7bit；含非 ASCII 字符时用 Base64，兼容不接纳 8BITMIME 的服务器
        $this->mail->Encoding = preg_match('/[^\x00-\x7F]/', $postData['body']) === 1
            ? PHPMailer::ENCODING_BASE64
            : PHPMailer::ENCODING_7BIT;

        // HTML 格式：text/html 正文 + 纯文本 AltBody（显式 altBody 优先，否则自动剥离标签）
        $format = $message instanceof Message\MailerMessage ? $message->getFormat() : 'text';
        $altBody = (string) ($postData['altBody'] ?? '');
        if ($format === 'html') {
            $this->mail->isHTML(true);
            $this->mail->AltBody = $altBody !== '' ? $altBody : strip_tags($postData['body']);
        } else {
            $this->mail->isHTML(false);
            $this->mail->AltBody = $altBody;
        }
    }

    public function sendTo(Message $message): bool
    {
        $this->buildMessage($message);

        $this->status = $this->mail->send();

        return $this->status;
    }

    public function request(Message $message): string
    {
        try {
            $this->content = $this->sendTo($message) ? 'success' : 'fail';
        } catch (\Exception $e) {
            $this->error_message = $this->mail->ErrorInfo;
            $this->content = 'fail';
        }

        return $this->content;
    }

    public function requestArray(Message $message): array
    {
        $resp = [];
        $this->request($message);
        if ($this->status) {
            $resp = [
                'code' => 0,
                'message' => 'success',
            ];
        } else {
            $resp = [
                'code' => 1,
                'message' => $this->mail->ErrorInfo,
            ];
        }

        return $resp;
    }
}
