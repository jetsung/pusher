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

class ServerChanMaxMessage extends Message
{
    private string $desp = '';  // 通知内容
    private string $title = ''; // 通知标题
    private string $short = ''; // 通知摘要
    private string $tags = '';  // 标签，多个用 | 分隔

    public function __construct(string $desp = '', string $title = '')
    {
        $this->desp = $desp;
        $this->title = $title;
    }

    public function setDesp(string $desp): self
    {
        $this->desp = $desp;

        return $this;
    }

    public function getDesp(): string
    {
        return $this->desp;
    }

    public function setTitle(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setShort(string $short): self
    {
        $this->short = $short;

        return $this;
    }

    public function getShort(): string
    {
        return $this->short;
    }

    public function setTags(string $tags): self
    {
        $this->tags = $tags;

        return $this;
    }

    public function getTags(): string
    {
        return $this->tags;
    }

    public function generateParams(): self
    {
        $this->params = [
            'title' => $this->title,
            'desp' => $this->desp,
        ];

        if ($this->short !== '') {
            $this->params['short'] = $this->short;
        }

        if ($this->tags !== '') {
            $this->params['tags'] = $this->tags;
        }

        return $this;
    }
}
