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

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Pusher\Channel\PushMe;
use Pusher\Message\PushMeMessage;

class PushMeTest extends TestCase
{
    private const DUMMY_KEY = 'PMtest1234';

    private static bool $PASS = false;
    private string $token = '';
    private string $customURL = '';
    private string $customToken = '';

    // captured requests: [uri, body]
    private array $requests = [];

    public function setUp(): void
    {
        $token = getenv('PUSHME_TOKEN');
        if ($token) {
            $this->token = $token;
        } else {
            self::$PASS = true;
        }

        $customURL = getenv('PUSHME_CUSTOM_URL');
        if ($customURL) {
            $this->customURL = $customURL;
        }

        $customToken = getenv('PUSHME_CUSTOM_TOKEN');
        if ($customToken) {
            $this->customToken = $customToken;
        }
    }

    public function skipTest(string $func, bool $skip = false): void
    {
        if (self::$PASS || $skip) {
            $this->markTestSkipped("skip {$func}");
        }
    }

    // 延时
    public function timeSleep(int $time = 5): void
    {
        sleep($time);
    }

    // ===== mock 单元测试（无环境变量依赖）=====

    private function newChannel(array $responses, string $token = self::DUMMY_KEY, string $temp_key = ''): PushMe
    {
        $this->requests = [];
        $mock = new MockHandler($responses);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::mapRequest(function (Request $request) {
            $this->requests[] = [
                'uri'  => (string) $request->getUri(),
                'body' => (string) $request->getBody(),
            ];

            return $request;
        }));

        $config = $token !== '' ? ['token' => $token] : [];
        if ($temp_key !== '') {
            $config['temp_key'] = $temp_key;
        }

        $channel = new PushMe($config);
        $channel->setClient(new Client(['handler' => $stack]));

        return $channel;
    }

    public function testPushKeyCredential(): void
    {
        $channel = $this->newChannel([
            new Response(200, [], 'success'),
        ]);
        $channel->request(new PushMeMessage('内容', '标题'));

        $this->assertTrue($channel->getStatus());
        parse_str($this->requests[0]['body'], $fields);
        $this->assertSame(self::DUMMY_KEY, $fields['push_key']);
        $this->assertArrayNotHasKey('temp_key', $fields);
        $this->assertSame('标题', $fields['title']);
        $this->assertSame('内容', $fields['content']);
        $this->assertSame('text', $fields['type']);
    }

    public function testTempKeyOnly(): void
    {
        $channel = $this->newChannel([
            new Response(200, [], 'success'),
        ], '', 'tk');
        $channel->request(new PushMeMessage('内容'));

        $this->assertTrue($channel->getStatus());
        parse_str($this->requests[0]['body'], $fields);
        $this->assertSame('tk', $fields['temp_key']);
        $this->assertArrayNotHasKey('push_key', $fields, '仅提供 temp_key 时请求不携带 push_key');
    }

    public function testMissingCredentialsDoesNotSendRequest(): void
    {
        $channel = $this->newChannel([
            // 若发起请求将失败
            new Response(500),
        ], '');
        $channel->request(new PushMeMessage('内容'));

        $this->assertFalse($channel->getStatus());
        $this->assertNotSame('', $channel->getErrMessage());
        $this->assertSame([], $this->requests, '凭据缺失不应发起 HTTP 请求');
    }

    public function testRequestUrl(): void
    {
        $channel = $this->newChannel([
            new Response(200, [], 'success'),
        ]);
        $channel->request(new PushMeMessage('内容'));

        $this->assertSame('https://push.i-i.me/', $this->requests[0]['uri'], '默认请求地址为官方服务');
    }

    public function testCustomServerUrl(): void
    {
        $channel = $this->newChannel([
            new Response(200, [], 'success'),
        ]);
        $channel->setURL('https://192.168.1.100:3010');
        $channel->request(new PushMeMessage('内容'));

        $this->assertSame('https://192.168.1.100:3010/', $this->requests[0]['uri']);
    }

    public function testSuccessText(): void
    {
        $channel = $this->newChannel([
            new Response(200, [], 'success'),
        ]);
        $channel->request(new PushMeMessage('内容'));

        $this->assertTrue($channel->getStatus());
        $this->assertSame('', $channel->getErrMessage());
    }

    public function testSuccessTextWithTrailingWhitespace(): void
    {
        $channel = $this->newChannel([
            new Response(200, [], "success\n"),
        ]);
        $channel->request(new PushMeMessage('内容'));

        $this->assertTrue($channel->getStatus(), 'success 文本允许尾随空白');
    }

    public function testBusinessFailureOnHttp200(): void
    {
        $channel = $this->newChannel([
            new Response(200, [], 'push_key 无效'),
        ]);
        $channel->request(new PushMeMessage('内容'));

        $this->assertFalse($channel->getStatus(), 'HTTP 2xx 但文本非 success 应判定失败');
        $this->assertStringContainsString('push_key 无效', $channel->getErrMessage());
    }

    public function testHttpError(): void
    {
        $channel = $this->newChannel([
            new Response(500, [], 'Internal Server Error'),
        ]);
        $channel->request(new PushMeMessage('内容'));

        $this->assertFalse($channel->getStatus());
        $this->assertStringContainsString('Internal Server Error', $channel->getErrMessage(), '非 2xx 失败原因取响应文本');
    }

    // ===== 集成测试（环境变量 PUSHME_TOKEN gated）=====

    public static function additionProvider(): array
    {
        return [
            [ '', 'Pusher通知'],
            [ '提醒', 'Pusher通知markdown', 'markdown', '2026-12-31 12:00:00' ],
        ];
    }

    /**
     * @dataProvider additionProvider
     *
     * @return void
     */
    public function testCases(
        string $title,
        string $content,
        string $type = '',
        string $date = ''
    ): void {
        $this->skipTest(__METHOD__);
        $this->timeSleep(5);

        $channel = new PushMe();
        $channel->setToken($this->token);

        $message = new PushMeMessage($content);
        if ($title !== '') {
            $message->setTitle($title);
        }
        if ($type !== '') {
            $message->setType($type);
        }
        if ($date !== '') {
            $message->setDate($date);
        }

        $channel->request($message);

        echo "\n";
        if (!$channel->getStatus()) {
            var_dump($channel->getErrMessage(), $channel->getContents());
        }
        $this->assertTrue($channel->getStatus());
    }

    public function testCustomServer(): void
    {
        $this->skipTest(__METHOD__, $this->customURL === '');
        $this->timeSleep(5);

        // 自建服务的 key 未配置时沿用 PUSHME_TOKEN
        $push_key = $this->customToken !== '' ? $this->customToken : $this->token;

        $channel = new PushMe();
        $channel->setURL($this->customURL)
            ->setToken($push_key);

        $message = new PushMeMessage('Pusher通知自定义服务器', '自建服务器');
        $channel->request($message);

        echo "\n";
        if (!$channel->getStatus()) {
            var_dump($channel->getErrMessage(), $channel->getContents());
        }
        $this->assertTrue($channel->getStatus());
    }
}
