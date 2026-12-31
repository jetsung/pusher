<?php declare(strict_types=1);

/*
 * This file is part of Pusher.
 *
 * (c) Jetsung Chan <jetsungchan@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Pusher\Message;

use Pusher\Message;

class PushMeMessage extends Message
{
    private const DEFAULT_TITLE = '新消息';
    private const DEFAULT_TYPE  = 'text';

    private string $title   = self::DEFAULT_TITLE; // 通知标题，未设置时使用默认标题
    private string $content = '';                  // 通知内容
    private string $type    = self::DEFAULT_TYPE;  // 消息类型：text / markdown / html / url
    private string $date    = '';                  // 消息时间：YYYY-mm-dd HH:ii:ss（可选）

    public function __construct(string $content = '', string $title = '', string $type = '')
    {
        $this->content = $content;
        $this->setTitle($title);
        $this->setType($type);
    }

    public function setTitle(string $title): self
    {
        $this->title = $title !== '' ? $title : self::DEFAULT_TITLE;

        return $this;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setContent(string $content): self
    {
        $this->content = $content;

        return $this;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function setType(string $type): self
    {
        $this->type = $type !== '' ? $type : self::DEFAULT_TYPE;

        return $this;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setDate(string $date): self
    {
        $this->date = $date;

        return $this;
    }

    public function getDate(): string
    {
        return $this->date;
    }

    public function generateParams(): self
    {
        $this->params = [
            'title'   => $this->title,
            'content' => $this->content,
            'type'    => $this->type,
        ];

        // date 仅在设置时携带
        if ($this->date !== '') {
            $this->params['date'] = $this->date;
        }

        return $this;
    }
}
