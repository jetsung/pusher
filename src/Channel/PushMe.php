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

use Exception;
use GuzzleHttp\Client;
use Pusher\Message;
use Pusher\Pusher;

class PushMe extends \Pusher\Channel
{
    private string $uri_template = '%s/';

    protected string $default_url = 'https://push.i-i.me';
    protected string $method = Pusher::METHOD_POST;

    private string $temp_key = ''; // 临时凭据（可选，过期自动失效）

    private ?Client $client = null;

    public function __construct(array $config = [])
    {
        if (isset($config['temp_key'])) {
            $this->temp_key = $config['temp_key'];
            unset($config['temp_key']);
        }

        parent::configureDefaults($config);
    }

    // 注入 HTTP 客户端（测试用）
    public function setClient(Client $client): self
    {
        $this->client = $client;

        return $this;
    }

    private function getClient(): Client
    {
        if ($this->client === null) {
            $this->client = new Client();
        }

        return $this->client;
    }

    public function setTempKey(string $temp_key): self
    {
        $this->temp_key = $temp_key;

        return $this;
    }

    public function getTempKey(): string
    {
        return $this->temp_key;
    }

    public function doCheck(Message $message): self
    {
        $this->params = $message->getParams();

        // 主凭据 push_key 走 token（setToken() 注入）；仅提供 temp_key 时不携带 push_key
        if ($this->token !== '') {
            $this->params['push_key'] = $this->token;
        }
        if ($this->temp_key !== '') {
            $this->params['temp_key'] = $this->temp_key;
        }

        $this->request_url = sprintf($this->uri_template, $this->config['url']);

        return $this;
    }

    // PushMe 响应为纯文本而非 JSON: 覆写 request() 按响应文本判定，失败原因取响应文本
    public function request(Message $message): string
    {
        // 凭据校验: push_key 或 temp_key 至少其一，缺失时不发请求
        if ($this->token === '' && $this->temp_key === '') {
            $this->error_message = 'push_key 与 temp_key 至少提供其一';
            $this->status = false;

            return '';
        }

        $this->doCheck($message);

        $options = $this->options;
        $options['form_params'] = $this->params;

        try {
            $this->response = $this->getClient()->request($this->method, $this->request_url, $options);
        } catch (Exception $e) {
            $this->status = false;
            if ($this->error_message === '') {
                $this->error_message = $e->getMessage();
            }

            return '';
        }

        $status_code = $this->response->getStatusCode();
        $text = $this->response->getBody()->getContents();

        if ($status_code >= 200 && $status_code <= 299) {
            $this->content = $text;
        }

        $trimmed = trim($text);
        if ($status_code >= 200 && $status_code <= 299 && $trimmed === 'success') {
            $this->status = true;

            return $this->content;
        }

        // 失败: 2xx 但文本非 success（业务失败）或非 2xx，失败原因取响应文本
        $this->status = false;
        if ($trimmed !== '') {
            $this->error_message = $trimmed;
        } elseif ($this->error_message === '') {
            $this->error_message = sprintf('请求失败 (HTTP %d)', $status_code);
        }

        return $this->content;
    }
}
