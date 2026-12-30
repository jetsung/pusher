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

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Pusher\Message;
use Pusher\Pusher;
use Pusher\Utils;

class ServerChanMax extends \Pusher\Channel
{
    private const KEY_PATTERN = '/^scx-(\d+)-/';
    private const MAX_RETRIES = 1;   // 429 最多重试次数，绝不死循环
    private const TIMEOUT = 10;      // 请求超时（秒）

    protected string $default_url = 'https://max.ft07.com';
    protected string $method = Pusher::METHOD_JSON;

    private string $send_key = '';   // SendKey，绝不打印
    private string $uid = '';        // 从 SendKey 解析的用户 ID
    private string $request_id = ''; // X-Request-ID，用于排障

    private ?Client $client = null;

    public function __construct(array $config = [])
    {
        // 构造参数 token 优先，其次读取环境变量 SERVERCHAN_TOKEN
        if (!isset($config['token'])) {
            $env = getenv('SERVERCHAN_TOKEN');
            if ($env !== false && $env !== '') {
                $config['token'] = $env;
            }
        }

        parent::configureDefaults($config);

        if ($this->token === '') {
            $this->error_message = '未设置 Token（环境变量 SERVERCHAN_TOKEN）';

            return;
        }

        $this->parseKey($this->token);
    }

    // 注入 HTTP 客户端（测试用）
    public function setClient(Client $client): self
    {
        $this->client = $client;

        return $this;
    }

    // 脱敏后的 Key 形式，如 scx-123456-***
    public function maskedKey(): string
    {
        return $this->uid !== ''
            ? sprintf('scx-%s-***', $this->uid)
            : 'scx-***';
    }

    public function getRequestID(): string
    {
        return $this->request_id;
    }

    // 用正则 ^scx-(\d+)- 解析 <uid> 并拼装请求地址
    private function parseKey(string $key): void
    {
        if (preg_match(self::KEY_PATTERN, $key, $matches) !== 1) {
            $this->error_message = 'SendKey 格式非法（应为 scx-<uid>-<24位base62>，当前: ' . $this->maskedKey() . '）';

            return;
        }

        $this->send_key = $key;
        $this->uid = $matches[1];
        $this->request_url = sprintf('https://%s.max.ft07.com/v1/send', $this->uid);
    }

    public function doCheck(Message $message): self
    {
        $this->params = $message->getParams();

        return $this;
    }

    public function doAfter(): self
    {
        $resp = Utils::strToArray($this->content);
        $this->status = (int) ($resp['code'] ?? 0) === 0;

        return $this;
    }

    public function request(Message $message): string
    {
        $this->doCheck($message);

        // SendKey 非法：不发请求
        if ($this->error_message !== '') {
            $this->status = false;

            return '';
        }

        // title 必填：不发请求
        if (!isset($this->params['title']) || $this->params['title'] === '') {
            $this->error_message = 'title 必填';
            $this->status = false;

            return '';
        }

        $options = [
            'timeout' => self::TIMEOUT,
            // 关闭 Guzzle 默认的 http_errors 中间件：429 等状态码由本渠道自行处理（退避重试）
            'http_errors' => false,
            'headers' => [
                'Authorization' => 'Bearer ' . $this->send_key,
            ],
            'json' => $this->params,
        ];

        $retries = 0;
        try {
            while (true) {
                $response = $this->getClient()->request('POST', $this->request_url, $options);
                $status_code = $response->getStatusCode();
                $this->request_id = $response->getHeaderLine('X-Request-ID');

                // 429：读取 Retry-After 退避后重试，最多 MAX_RETRIES 次
                if ($status_code === 429 && $retries < self::MAX_RETRIES) {
                    $retries++;
                    sleep($this->retryAfterSeconds($response));
                    continue;
                }

                $body = $response->getBody()->getContents();

                if ($status_code >= 200 && $status_code <= 299) {
                    $this->content = $body;
                    $this->doAfter();

                    return $this->content;
                }

                // 非成功响应（含重试后仍 429）：解析可得的 JSON 并失败
                $this->status = false;
                $this->error_message = sprintf('请求失败 (HTTP %d, request_id: %s)', $status_code, $this->request_id);

                return '';
            }
        } catch (GuzzleException $e) {
            $this->status = false;
            $this->error_message = sprintf('请求异常 (%s, request_id: %s)', $e->getMessage(), $this->request_id);

            return '';
        }
    }

    private function getClient(): Client
    {
        if ($this->client === null) {
            $this->client = new Client();
        }

        return $this->client;
    }

    // 解析 Retry-After：数字秒优先，HTTP-date 兜底，缺失按 1s
    private function retryAfterSeconds(\Psr\Http\Message\ResponseInterface $response): int
    {
        $value = trim($response->getHeaderLine('Retry-After'));
        if ($value === '') {
            return 1;
        }

        if (ctype_digit($value)) {
            return (int) $value;
        }

        $ts = strtotime($value);
        if ($ts !== false) {
            return max(0, $ts - time());
        }

        return 1;
    }
}
