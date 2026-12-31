<?php declare(strict_types=1);

/*
 * This file is part of Pusher.
 *
 * (c) Jetsung Chan <jetsungchan@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Pusher\Tests\Channels;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Pusher\Channel\Mailer;
use Pusher\Message\MailerMessage;
use Pusher\Utils;

class MailerTest extends TestCase
{
    private string $base_url = '';
    private string $sender = '';
    private string $password = '';
    private string $from = '';
    private string $to = '';

    private static bool $PASS = false;

    public function setUp(): void
    {
        $host_port = getenv('SMTP_HOST_PORT');
        $user = getenv('SMTP_USER');
        $password = getenv('SMTP_PASSWORD');

        if ($host_port && $user && $password) {
            // base_url: 主机:端口, 无前缀按端口推断安全模式（465→SSL, 587→STARTTLS）
            $this->base_url = $host_port;
            $this->sender = $user;
            $this->password = $password;
            $this->from = getenv('SMTP_FROM') ?: '';
            $this->to = getenv('SMTP_TO') ?: '';
        } else {
            self::$PASS = true;
        }
    }

    public function skipTest(string $func, bool $skip = false): void
    {
        if (self::$PASS || $skip) {
            $this->markTestSkipped("skip {$func}");
        }
    }

    public static function additionProvider(): array
    {
        $context = stream_context_create(['http' => ['timeout' => 5]]);
        $content = file_get_contents('https://getbootstrap.com/docs/5.1/examples/cover/', false, $context) ?? '';

        return [
            [ 'Pusher通知邮件发送功能', '这里是邮件 HTML 格式的正文内容，详情 <a href="https://github.com/idev-sig/pusher" target="_blank"><strong>点击查看项目网站</strong></a>', '这里是纯文本格式的正文内容'],
            [ 'Pusher通知邮件发送功能（网页）', $content, '这里是纯文本格式的正文内容'],
        ];
    }

    /**
     * @dataProvider additionProvider
     *
     * @return void
     */
    public function testCases(string $subject = '', string $body = '', string $altBody = ''): void
    {
        $this->skipTest(__METHOD__);

        $config = [
            'base_url' => $this->base_url,
            'username' => $this->sender,
            'password' => $this->password,
        ];

        if ($this->from !== '') {
            $config['from'] = $this->from;
        }

        if ($this->to !== '') {
            $config['to'] = $this->to;
        }

        $channel = new Mailer($config);
        $channel->setSMTPDebug(false)->setSMTPAuth(true);

        $message = new MailerMessage($body, $subject, $altBody);

        $channel->request($message);
        $this->assertTrue($channel->getStatus());
    }

    // ---------- 以下为单元测试（无网络） ----------

    private function newChannel(): Mailer
    {
        return new Mailer([
            'base_url' => 'smtps://smtp.test.local',
            'from' => '测试昵称 <from@test.com>',
            'to' => 'a@x.com, b@y.com',
            'username' => 'user',
            'password' => 'pass',
        ]);
    }

    public function testParseSmtpServer(): void
    {
        // 协议前缀决定安全模式与默认端口
        $this->assertSame(['host' => 'smtp.example.com', 'port' => 465, 'security' => 'ssl'], Utils::parseSmtpServer('smtps://smtp.example.com'));
        $this->assertSame(['host' => 'smtp.example.com', 'port' => 587, 'security' => 'starttls'], Utils::parseSmtpServer('smtp+starttls://smtp.example.com'));
        $this->assertSame(['host' => 'smtp.example.com', 'port' => 25, 'security' => 'opportunistic'], Utils::parseSmtpServer('smtp://smtp.example.com'));

        // 无前缀按端口推断
        $this->assertSame(['host' => 'smtp.example.com', 'port' => 587, 'security' => 'starttls'], Utils::parseSmtpServer('smtp.example.com:587'));
        $this->assertSame(['host' => 'smtp.example.com', 'port' => 465, 'security' => 'ssl'], Utils::parseSmtpServer('smtp.example.com:465'));
        $this->assertSame(['host' => 'smtp.example.com', 'port' => 25, 'security' => 'opportunistic'], Utils::parseSmtpServer('smtp.example.com'));
        $this->assertSame(['host' => 'smtp.example.com', 'port' => 2525, 'security' => 'opportunistic'], Utils::parseSmtpServer('smtp.example.com:2525'));

        // 显式端口优先
        $this->assertSame(['host' => 'smtp.example.com', 'port' => 2465, 'security' => 'ssl'], Utils::parseSmtpServer('smtps://smtp.example.com:2465'));
    }

    public function testParseSmtpServerInvalid(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Utils::parseSmtpServer('http://smtp.example.com');
    }

    public function testParseSmtpServerMissingHost(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Utils::parseSmtpServer('');
    }

    public function testParseSmtpServerInvalidPort(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Utils::parseSmtpServer('smtp.example.com:99999');
    }

    public function testParseSmtpServerEmbeddedCredentials(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Utils::parseSmtpServer('user:pass@smtp.example.com');
    }

    public function testParseSmtpServerInvalidHostname(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Utils::parseSmtpServer('smtp exa mple.com');
    }

    public function testParseEmailRecipients(): void
    {
        // 字符串：空白、逗号、分号均可分隔
        $this->assertSame(['a@x.com', 'b@y.com', 'c@z.com'], Utils::parseEmailRecipients('a@x.com, b@y.com; c@z.com'));

        // 数组逐项拆分
        $this->assertSame(['a@x.com', 'b@y.com', 'd@w.com'], Utils::parseEmailRecipients(['a@x.com', 'b@y.com; d@w.com']));

        // 单地址
        $this->assertSame(['a@x.com'], Utils::parseEmailRecipients('a@x.com'));
    }

    public function testParseEmailRecipientsEmpty(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Utils::parseEmailRecipients('   ');
    }

    public function testParseEmailRecipientsInvalidPiece(): void
    {
        try {
            Utils::parseEmailRecipients('a@x.com, bad');
            $this->fail('应抛出异常');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('bad', $e->getMessage());
        }
    }

    public function testConstructorInvalidScheme(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Mailer(['base_url' => 'http://smtp.test.local']);
    }

    public function testConstructorAuthNotPaired(): void
    {
        try {
            new Mailer(['base_url' => 'smtp://smtp.test.local', 'password' => 'pass']);
            $this->fail('应抛出异常');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('username', $e->getMessage());
        }
    }

    public function testConstructorInvalidFrom(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Mailer(['base_url' => 'smtp://smtp.test.local', 'from' => 'bad-addr']);
    }

    public function testConstructorInvalidTo(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Mailer(['base_url' => 'smtp://smtp.test.local', 'to' => 'a@x.com, bad']);
    }

    public function testStandardHeadersAndHTML(): void
    {
        $channel = $this->newChannel();
        $channel->mail->addCustomHeader('X-Custom', 'v1');

        $message = new MailerMessage('<p>中文 <strong>HTML</strong> 内容</p>', '推送主题');
        $message->setFormat('html');
        $postData = $message->getParams();

        $this->mailBuild($channel, $message);

        $mime = $channel->mail->getSentMIMEMessage();

        $this->assertStringContainsString('From: =?utf-8?', $mime, '显示名保留（UTF-8 编码）');
        $this->assertStringContainsString('To: a@x.com, b@y.com', $mime);
        $this->assertStringContainsString('Subject: =?utf-8?', $mime);
        $this->assertStringContainsString('Date: ', $mime);
        $this->assertStringContainsString('@test.com>', $mime, 'Message-ID 域名取自发件人地址');
        $this->assertStringContainsString('User-Agent: pusher/', $mime);
        $this->assertStringContainsString('X-Custom: v1', $mime);
        $this->assertStringContainsString('text/html', $mime, 'HTML 格式正文');
        $this->assertStringContainsString('Content-Transfer-Encoding: base64', $mime, '非 ASCII 内容 Base64 CTE');

        // AltBody 自动剥离标签
        $this->assertSame(strip_tags($postData['body']), $channel->mail->AltBody);
        $this->assertSame('', $postData['altBody']);
    }

    public function testTextFormatAndAsciiSevenBit(): void
    {
        $channel = $this->newChannel();

        // 纯 ASCII 正文 → 7bit 传输编码
        $message = new MailerMessage('plain ascii content', 'ascii subject');

        $this->mailBuild($channel, $message);

        $mime = $channel->mail->getSentMIMEMessage();
        $this->assertStringContainsString('text/plain', $mime);
        // PHPMailer 7 对默认值 7bit 不显式输出 CTE 头（RFC 2045 默认隐含），在属性层面断言
        $this->assertSame('7bit', $channel->mail->Encoding, '纯 ASCII 用 7bit');
        $this->assertStringNotContainsString('Content-Transfer-Encoding: 8bit', $mime);
        $this->assertSame('', $channel->mail->AltBody);
    }

    public function testExplicitAltBodyPriority(): void
    {
        $channel = $this->newChannel();

        $message = new MailerMessage('纯文本内容', '主题', '显式 AltBody');

        $this->mailBuild($channel, $message);

        $this->assertSame('显式 AltBody', $channel->mail->AltBody, '显式 altBody 优先');
    }

    // 构建 MIME 消息（不连接 SMTP）：调用产品的 buildMessage 构建逻辑
    private function mailBuild(Mailer $channel, MailerMessage $message): void
    {
        $channel->buildMessage($message);

        $this->assertTrue($channel->mail->preSend());
    }
}
