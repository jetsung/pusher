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
use Pusher\Channel\AbstractWebhook;
use Pusher\Channel\Webhook;
use Pusher\Channel\WebhookForm;
use Pusher\Channel\WebhookGet;
use Pusher\Message\WebhookMessage;
use Pusher\Pusher;

class WebhookTest extends TestCase
{
    private string $webhook_url = '';
    private string $webhook_params = '';
    private string $webhook_form_url = '';
    private string $webhook_form_params = '';
    private string $webhook_get_url = '';

    private static bool $PASS = false;

    public function setUp(): void
    {
        $this->webhook_url = getenv('WEBHOOK_URL') ?: '';
        $this->webhook_params = getenv('WEBHOOK_PARAMS') ?: '';
        $this->webhook_form_url = getenv('WEBHOOK_FORM_URL') ?: '';
        $this->webhook_form_params = getenv('WEBHOOK_FORM_PARAMS') ?: '';
        $this->webhook_get_url = getenv('WEBHOOK_GET_URL') ?: '';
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

    private array $requests = [];

    // 创建注入 MockHandler 的渠道，请求记录写入 $this->requests
    private function newChannel(AbstractWebhook $channel, array $responses = [new Response(200, [], '{"ok":true}')]): AbstractWebhook
    {
        $this->requests = [];
        $mock = new MockHandler($responses);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::mapRequest(function (Request $request) {
            $this->requests[] = [
                'uri' => (string) $request->getUri(),
                'method' => $request->getMethod(),
                'body' => (string) $request->getBody(),
                'content_type' => $request->getHeaderLine('Content-Type'),
            ];

            return $request;
        }));
        $channel->setClient(new Client(['handler' => $stack]));

        return $channel;
    }

    // 构造渠道配置: URL + 可选的参数映射（WEBHOOK_PARAMS 为 JSON 文本, 值里可用 {title}/{message}/{message_b64}）
    private function webhookConfig(string $url, string $params): array
    {
        $config = ['url' => $url];
        if ($params !== '') {
            $config['params'] = json_decode($params, true);
        }

        return $config;
    }

    private function newRealMessage(): WebhookMessage
    {
        $message = new WebhookMessage();
        $message->setTitle('Pusher通知[Webhook]标题')
            ->setMessage('**This** is desp. [项目地址](https://github.com/idev-sig/pusher)');

        return $message;
    }

    // POST JSON 推送
    public function testWebhookCases(): void
    {
        if ($this->webhook_url === '') {
            $this->markTestSkipped('skip WEBHOOK_URL');
        }

        $channel = new Webhook($this->webhookConfig($this->webhook_url, $this->webhook_params));

        $channel->request($this->newRealMessage());
        if (!$channel->getStatus()) {
            fwrite(STDERR, $channel->getErrMessage() . "\n");
        }
        $this->assertTrue($channel->getStatus());
    }

    // POST 表单推送
    public function testWebhookFormCases(): void
    {
        if ($this->webhook_form_url === '') {
            $this->markTestSkipped('skip WEBHOOK_FORM_URL');
        }

        $channel = new WebhookForm($this->webhookConfig($this->webhook_form_url, $this->webhook_form_params));

        $channel->request($this->newRealMessage());
        if (!$channel->getStatus()) {
            fwrite(STDERR, $channel->getErrMessage() . "\n");
        }
        $this->assertTrue($channel->getStatus());
    }

    // GET 查询串推送
    public function testWebhookGetCases(): void
    {
        if ($this->webhook_get_url === '') {
            $this->markTestSkipped('skip WEBHOOK_GET_URL');
        }

        $channel = new WebhookGet(['url' => $this->webhook_get_url]);

        $channel->request($this->newRealMessage());
        if (!$channel->getStatus()) {
            fwrite(STDERR, $channel->getErrMessage() . "\n");
        }
        $this->assertTrue($channel->getStatus());
    }

    public function testQQBotCases(): void
    {
        $this->skipTest(__METHOD__);
        $this->timeSleep(10);

        $token = getenv('QQBOT_TOKEN');
        $app_id = getenv('QQBOT_APP_ID');
        if (!$token || !$app_id) {
            $this->skipTest(__METHOD__, true);
        }

        $options = [
            'headers' => [
                'Authorization' => sprintf('Bot %s.%s', $app_id, $token),
            ],
        ];

        $uri = 'https://sandbox.api.sgroup.qq.com/users/@me/guilds';
        $channel = new Webhook();
        $channel->setReqURL($uri)
            ->setMethod(Pusher::METHOD_GET)
            ->setOptions($options);

        $message = new WebhookMessage();

        $channel->request($message);
        $this->assertEquals(200, $channel->getResponse()->getStatusCode());
    }

    // ---------- 以下为单元测试（MockHandler，无网络） ----------

    public function testDefaultParamsMapping(): void
    {
        $channel = $this->newChannel(new Webhook(['url' => 'https://example.com/hook']));
        $message = new WebhookMessage();
        $message->setTitle('标题')->setMessage('内容');

        $channel->request($message);

        $this->assertTrue($channel->getStatus());
        $body = json_decode($this->requests[0]['body'], true);
        $this->assertSame('标题', $body['title']);
        $this->assertSame('内容', $body['text']);
        $this->assertSame('POST', $this->requests[0]['method']);
        $this->assertStringContainsString('application/json', $this->requests[0]['content_type']);
    }

    public function testCustomMappingRendersLiteralAndNoDoubleReplace(): void
    {
        $channel = $this->newChannel(new Webhook([
            'url' => 'https://example.com/hook',
            'params' => [
                'title' => '{title}',
                'text' => '{message}',
                'sign' => 'xxx',
            ],
        ]));
        // 消息内容中出现的占位符不被再次替换
        $message = new WebhookMessage();
        $message->setMessage('正文含 {title} 占位符');

        $channel->request($message);

        $body = json_decode($this->requests[0]['body'], true);
        $this->assertSame('正文含 {title} 占位符', $body['text']);
        $this->assertSame('xxx', $body['sign']);
        $this->assertArrayNotHasKey('title', $body, '取值为空的字段不进入请求');
    }

    public function testMessageB64Placeholder(): void
    {
        $channel = $this->newChannel(new Webhook([
            'url' => 'https://example.com/hook',
            'params' => ['text' => '{message_b64}'],
        ]));
        $message = new WebhookMessage();
        $message->setMessage('a?'); // base64: YT8=（无 + /）；'???' → Pz8/ → URL-safe Pz8_

        $channel->request($message);
        $this->assertSame('YT8=', json_decode($this->requests[0]['body'], true)['text']);

        // '/' 替换为 '_'，'+' 替换为 '-'，填充 '=' 保留
        $channel = $this->newChannel(new Webhook([
            'url' => 'https://example.com/hook',
            'params' => ['text' => '{message_b64}'],
        ]));
        $message = new WebhookMessage();
        $message->setMessage('???'); // base64: Pz8/

        $channel->request($message);
        $this->assertSame('Pz8_', json_decode($this->requests[0]['body'], true)['text']);
    }

    public function testNonStringKeptAndEmptySkipped(): void
    {
        $channel = $this->newChannel(new Webhook([
            'url' => 'https://example.com/hook',
            'params' => [
                'text' => '{message}',
                'title' => '{title}',
                'count' => 123,
            ],
        ]));
        $message = new WebhookMessage();
        $message->setMessage('内容'); // title 未设置 → title 字段跳过

        $channel->request($message);

        $body = json_decode($this->requests[0]['body'], true);
        $this->assertSame('内容', $body['text']);
        $this->assertSame(123, $body['count'], '非字符串取值原样保留');
        $this->assertArrayNotHasKey('title', $body);
    }

    public function testParamsWithoutMessageRefFails(): void
    {
        $channel = $this->newChannel(new Webhook([
            'url' => 'https://example.com/hook',
            'params' => ['sign' => 'xxx'], // 无 {message} / {message_b64} 引用
        ]));

        $channel->request(new WebhookMessage(['text' => '旧式消息']));

        $this->assertFalse($channel->getStatus());
        $this->assertNotSame('', $channel->getErrMessage());
        $this->assertSame([], $this->requests, '校验失败不发请求');
    }

    public function testParamsNotMapFails(): void
    {
        $channel = $this->newChannel(new Webhook([
            'url' => 'https://example.com/hook',
            'params' => 'not-a-map',
        ]));

        $channel->request(new WebhookMessage());

        $this->assertFalse($channel->getStatus());
        $this->assertSame([], $this->requests);
    }

    public function testMissingURLFails(): void
    {
        $channel = $this->newChannel(new WebhookGet());

        $channel->request(new WebhookMessage());

        $this->assertFalse($channel->getStatus());
        $this->assertStringContainsString('缺少请求地址', $channel->getErrMessage());
        $this->assertSame([], $this->requests);
    }

    public function testSuccessByHTTPStatusOnly(): void
    {
        // 响应体业务码非 0：仍按 HTTP 状态码判定成功
        $channel = $this->newChannel(new Webhook(['url' => 'https://example.com/hook']), [
            new Response(200, [], '{"code":1,"message":"biz error"}'),
        ]);
        $message = new WebhookMessage();
        $message->setMessage('内容');

        $channel->request($message);
        $this->assertTrue($channel->getStatus());
    }

    public function testNon2xxFails(): void
    {
        $channel = $this->newChannel(new Webhook(['url' => 'https://example.com/hook']), [
            new Response(500, [], 'server error'),
        ]);
        $message = new WebhookMessage();
        $message->setMessage('内容');

        $channel->request($message);
        $this->assertFalse($channel->getStatus());
    }

    public function testGetVariantAppendsQueryAndKeepsExisting(): void
    {
        $channel = $this->newChannel(new WebhookGet(['url' => 'https://example.com/api?src=test']));
        $message = new WebhookMessage();
        $message->setTitle('标题')->setMessage('内容');

        $channel->request($message);

        $this->assertTrue($channel->getStatus());
        $this->assertSame('GET', $this->requests[0]['method']);
        $this->assertStringStartsWith('https://example.com/api?src=test&', $this->requests[0]['uri'], '已有查询参数保留');
        $this->assertStringContainsString('title=' . urlencode('标题'), $this->requests[0]['uri']);
        $this->assertStringContainsString('text=' . urlencode('内容'), $this->requests[0]['uri']);
    }

    public function testFormVariant(): void
    {
        $channel = $this->newChannel(new WebhookForm(['url' => 'https://example.com/hook']));
        $message = new WebhookMessage();
        $message->setTitle('标题')->setMessage('内容');

        $channel->request($message);

        $this->assertTrue($channel->getStatus());
        $this->assertSame('POST', $this->requests[0]['method']);
        $this->assertStringContainsString('application/x-www-form-urlencoded', $this->requests[0]['content_type']);
        parse_str($this->requests[0]['body'], $body);
        $this->assertSame('标题', $body['title']);
        $this->assertSame('内容', $body['text']);
    }

    public function testLegacyPassthroughUnchanged(): void
    {
        // 旧式用法：数组消息透传，不启用占位符渲染
        $channel = $this->newChannel(new Webhook(['url' => 'https://example.com/hook']));
        $channel->setMethod(Pusher::METHOD_JSON);

        $message = new WebhookMessage(['text' => '旧式消息', 'token' => 'abc']);

        $channel->request($message);

        $this->assertTrue($channel->getStatus());
        $body = json_decode($this->requests[0]['body'], true);
        $this->assertSame(['text' => '旧式消息', 'token' => 'abc'], $body, '数组消息原样透传');
    }
}
