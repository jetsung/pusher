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
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Pusher\Channel\ServerChanMax;
use Pusher\Message\ServerChanMaxMessage;

class ServerChanMaxTest extends TestCase
{
    private const DUMMY_KEY = 'scx-123456-AbCdEf0123456789AbCdEf01';

    // captured requests: [uri, headers, body, options]
    private array $requests = [];

    private MockHandler $mock;

    private function newChannel(array $responses, ?string $key = self::DUMMY_KEY): ServerChanMax
    {
        $this->mock = new MockHandler($responses);
        $stack = HandlerStack::create($this->mock);
        $stack->push(Middleware::mapRequest(function (Request $request) {
            // 记录请求（不含 Authorization 完整值，防泄漏），仅在测试内比对
            $this->requests[] = [
                'uri' => (string) $request->getUri(),
                'auth' => $request->getHeaderLine('Authorization'),
                'timeout' => null,
            ];

            return $request;
        }));

        $channel = new ServerChanMax(['token' => $key]);
        $channel->setClient(new Client(['handler' => $stack]));

        return $channel;
    }

    public function testValidKeyBuildsRequestUrlAndBearerAuth(): void
    {
        $channel = $this->newChannel([
            new Response(200, ['X-Request-ID' => 'req-ok'], '{"code":0,"message":"ok"}'),
        ]);
        $message = new ServerChanMaxMessage('内容', '标题');
        $channel->request($message);

        $this->assertTrue($channel->getStatus());
        $this->assertSame('https://123456.max.ft07.com/v1/send', $this->requests[0]['uri']);
        $this->assertSame('Bearer ' . self::DUMMY_KEY, $this->requests[0]['auth']);
        $this->assertSame('req-ok', $channel->getRequestID());
    }

    public function testInvalidKeyDoesNotSendRequest(): void
    {
        $channel = $this->newChannel([
            // 若发起请求将失败
            new Response(500),
        ], 'invalid-key');

        $channel->request(new ServerChanMaxMessage('内容', '标题'));

        $this->assertFalse($channel->getStatus());
        $this->assertNotSame('', $channel->getErrMessage());
        $this->assertSame([], $this->requests, '非法 Key 不应发起 HTTP 请求');
    }

    public function testMissingKeyDoesNotSendRequest(): void
    {
        putenv('SERVERCHAN_TOKEN');
        $channel = $this->newChannel([new Response(500)], '');
        $channel->request(new ServerChanMaxMessage('内容', '标题'));

        $this->assertFalse($channel->getStatus());
        $this->assertSame([], $this->requests);
    }

    public function testMissingTitleDoesNotSendRequest(): void
    {
        $channel = $this->newChannel([new Response(500)]);
        $channel->request(new ServerChanMaxMessage('内容'));

        $this->assertFalse($channel->getStatus());
        $this->assertSame([], $this->requests);
    }

    public function testOptionalShortAndTagsSentInBody(): void
    {
        $capturedBody = '';
        $mock = new MockHandler([
            new Response(200, ['X-Request-ID' => 'req-1'], '{"code":0}'),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::mapRequest(function (Request $request) use (&$capturedBody) {
            $capturedBody = (string) $request->getBody();

            return $request;
        }));

        $channel = new ServerChanMax(['token' => self::DUMMY_KEY]);
        $channel->setClient(new Client(['handler' => $stack]));

        $message = new ServerChanMaxMessage('内容', '标题');
        $message->setShort('摘要')->setTags('dev|test');
        $channel->request($message);

        $body = json_decode($capturedBody, true);
        $this->assertSame('标题', $body['title']);
        $this->assertSame('内容', $body['desp']);
        $this->assertSame('摘要', $body['short']);
        $this->assertSame('dev|test', $body['tags']);
    }

    public function testRetryAfter429Succeeds(): void
    {
        $channel = $this->newChannel([
            new Response(429, ['Retry-After' => '0', 'X-Request-ID' => 'req-429'], '{"code":429}'),
            new Response(200, ['X-Request-ID' => 'req-2'], '{"code":0,"message":"ok"}'),
        ]);
        $channel->request(new ServerChanMaxMessage('内容', '标题'));

        $this->assertTrue($channel->getStatus());
        $this->assertSame('req-2', $channel->getRequestID());
        $this->assertCount(2, $this->requests);
    }

    public function testNoInfiniteRetryOn429(): void
    {
        $channel = $this->newChannel([
            new Response(429, ['Retry-After' => '0', 'X-Request-ID' => 'req-a'], '{}'),
            new Response(429, ['Retry-After' => '0', 'X-Request-ID' => 'req-b'], '{}'),
            // 若重试超过 1 次，MockHandler 队列耗尽将抛异常
            new Response(429),
        ]);
        $channel->request(new ServerChanMaxMessage('内容', '标题'));

        $this->assertFalse($channel->getStatus());
        $this->assertCount(2, $this->requests, '429 后最多重试 1 次');
        $this->assertStringContainsString('HTTP 429', $channel->getErrMessage());
        $this->assertStringContainsString('req-b', $channel->getErrMessage());
    }

    public function testTimeoutErrorMaskedKey(): void
    {
        $channel = $this->newChannel([
            new ConnectException('cURL error 28: Connection timed out', new Request('POST', 'https://123456.max.ft07.com/v1/send')),
        ]);
        $channel->request(new ServerChanMaxMessage('内容', '标题'));

        $this->assertFalse($channel->getStatus());
        $this->assertStringNotContainsString(self::DUMMY_KEY, $channel->getErrMessage());
        $this->assertStringNotContainsString(self::DUMMY_KEY, $channel->maskedKey());
        $this->assertSame('scx-123456-***', $channel->maskedKey());
    }
}
