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
use GuzzleHttp\Psr7\Response;
use Pusher\Message;
use Pusher\Message\WebhookMessage;
use Pusher\Pusher;

/**
 * Webhook 渠道公共基类：请求地址、参数映射（占位符渲染）与成功判定。
 *
 * 三种投递变体（POST JSON / POST 表单 / GET 查询串）仅声明 method 差异。
 */
abstract class AbstractWebhook extends \Pusher\Channel
{
    // 参数映射字符串取值里的占位符（较长的名字放前面）
    protected const PLACEHOLDER_PATTERN = '/\{(message_b64|message|title)\}/';

    // 未提供 params 时的参数映射
    protected const DEFAULT_PARAMS = [
        'title' => '{title}',
        'text' => '{message}',
    ];

    protected string $base_url = '';      // 完整请求地址（原样使用，保留已有查询参数）
    protected string $message_title = ''; // 渲染源：标题
    protected string $message_text = '';  // 渲染源：消息内容

    private ?Client $client = null;

    public function __construct(array $config = [])
    {
        parent::configureDefaults($config);

        // 请求地址原样保存：不走基类 setURL 的校验与 rtrim，保留末尾斜杠与已有查询参数
        $this->base_url = trim((string) ($config['base_url'] ?? $config['url'] ?? ''));

        // 渠道级参数映射模板：构造期校验
        if (array_key_exists('params', $config) && $config['params'] !== null) {
            $error = $this->validateTemplate($config['params']);
            if ($error !== '') {
                $this->error_message = $error;
            }
        }
    }

    // 注入 HTTP 客户端（测试用）
    public function setClient(Client $client): self
    {
        $this->client = $client;

        return $this;
    }

    // 设置完整请求地址（优先级高于 base_url）
    public function setReqURL(string $url): self
    {
        $this->request_url = $url;

        return $this;
    }

    // params 校验：必须为映射，且至少有一个字符串取值引用 {message} 或 {message_b64}（消息不能因映射写错而丢失）
    protected function validateTemplate(mixed $template): string
    {
        if (!is_array($template)) {
            return 'params 必须为映射';
        }

        foreach ($template as $value) {
            if (is_string($value) && (str_contains($value, '{message}') || str_contains($value, '{message_b64}'))) {
                return '';
            }
        }

        return 'params 至少有一个字符串取值须包含 {message} 或 {message_b64}';
    }

    // 占位符渲染：单次扫描完成替换，消息内容中出现的占位符不会被再次替换
    protected function renderTemplate(array $template): array
    {
        $body = [];
        foreach ($template as $name => $value) {
            if (!is_string($value)) {
                $body[$name] = $value; // 非字符串取值原样保留
                continue;
            }

            $rendered = preg_replace_callback(
                self::PLACEHOLDER_PATTERN,
                fn (array $matches): string => match ($matches[1]) {
                    'message' => $this->message_text,
                    'title' => $this->message_title,
                    // {message_b64}: 消息的 URL-safe Base64，保留填充的 =
                    'message_b64' => strtr(base64_encode($this->message_text), '+/', '-_'),
                },
                $value,
            );

            // 取值为空的字段不进入请求
            if ($rendered === '') {
                continue;
            }

            $body[$name] = $rendered;
        }

        return $body;
    }

    /**
     * 请求前准备：决定渲染或透传，并渲染参数。
     *
     * @return bool 是否为渲染模式（false = 旧式透传：消息数组原样发送）
     */
    protected function prepare(Message $message): bool
    {
        // 渲染源：WebhookMessage 的新式字段，或普通消息数组中的 title/message/text 键
        if ($message instanceof WebhookMessage) {
            $this->message_title = $message->getTitle();
            $this->message_text = $message->getMessage();
        } else {
            $data = $message->getParams();
            $this->message_title = (string) ($data['title'] ?? '');
            $this->message_text = (string) ($data['message'] ?? $data['text'] ?? '');
        }

        $template = $this->config['params'] ?? null;

        if ($template === null) {
            // 新式消息（设置了标题或内容）→ 使用默认参数映射
            if ($this->message_title !== '' || $this->message_text !== '') {
                $template = self::DEFAULT_PARAMS;
            } else {
                return false;
            }
        }

        $error = $this->validateTemplate($template);
        if ($error !== '') {
            $this->error_message = $error;

            return true;
        }

        $this->params = $this->renderTemplate($template);

        return true;
    }

    public function request(Message $message): string
    {
        $this->doCheck($message);

        // 地址校验：setReqURL 优先，其次 base_url
        $url = $this->request_url !== '' ? $this->request_url : $this->base_url;
        if (trim($url) === '') {
            $this->error_message = '缺少请求地址 base_url';
        }

        if ($this->error_message !== '') {
            $this->status = false;

            return '';
        }

        $rendered = $this->prepare($message);
        if ($this->error_message !== '') {
            $this->status = false;

            return '';
        }

        // GET 变体：渲染参数进入查询串，地址中已有的查询参数保留
        if ($rendered && $this->method === Pusher::METHOD_GET) {
            $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($this->params);
            $this->request_url = $url;
            $this->params = [];
        }

        $this->response = $this->send($this->method, $url, $this->params, $this->options);

        // 成功判定只看 HTTP 状态码，不解析接收端业务码
        $status_code = $this->response->getStatusCode();
        if ($status_code >= 200 && $status_code <= 299) {
            $this->content = $this->response->getBody()->getContents();
            $this->status = true;
        }

        return $this->content;
    }

    public function send(string $method = Pusher::METHOD_GET, string $uri = '', array $data = [], array $options = []): Response
    {
        $method = strtoupper($method);
        if ($method === Pusher::METHOD_JSON) {
            $method = Pusher::METHOD_POST;
            $options['json'] = $data;
        } elseif ($method === Pusher::METHOD_POST) {
            $options['form_params'] = $data;
        } else {
            $method = Pusher::METHOD_GET;
        }

        try {
            return $this->getClient()->request($method, $uri, $options);
        } catch (\Exception $e) {
            $status_code = $e->getCode();
            if ($status_code === 0) {
                $status_code = 408; // 请求超时 （比如 proxy 错误）
            }
            $this->error_message = $e->getMessage();

            return new Response($status_code);
        }
    }

    private function getClient(): Client
    {
        if ($this->client === null) {
            $this->client = new Client();
        }

        return $this->client;
    }
}
