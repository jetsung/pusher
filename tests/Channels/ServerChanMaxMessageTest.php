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

use PHPUnit\Framework\TestCase;
use Pusher\Message\ServerChanMaxMessage;

class ServerChanMaxMessageTest extends TestCase
{
    public function testTitleIsRequired(): void
    {
        $message = new ServerChanMaxMessage('内容', '标题');
        $params = $message->getParams();

        $this->assertArrayHasKey('title', $params);
        $this->assertSame('标题', $params['title']);
        $this->assertSame('内容', $params['desp']);
    }

    public function testOptionalShortAndTags(): void
    {
        $message = new ServerChanMaxMessage('内容', '标题');
        $message->setShort('摘要')->setTags('dev|test');
        $params = $message->getParams();

        $this->assertSame('摘要', $params['short']);
        $this->assertSame('dev|test', $params['tags']);
    }

    public function testMissingTitleYieldsEmptyTitleParam(): void
    {
        $message = new ServerChanMaxMessage('内容');
        $params = $message->getParams();

        $this->assertSame('', $params['title']);
        $this->assertArrayNotHasKey('short', $params);
        $this->assertArrayNotHasKey('tags', $params);
    }
}
