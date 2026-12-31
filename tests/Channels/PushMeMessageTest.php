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
use Pusher\Message\PushMeMessage;

class PushMeMessageTest extends TestCase
{
    public function testDefaults(): void
    {
        $message = new PushMeMessage('内容');
        $params = $message->getParams();

        $this->assertSame('新消息', $params['title'], '未设置标题时使用默认标题');
        $this->assertSame('内容', $params['content']);
        $this->assertSame('text', $params['type'], '未设置类型时使用默认类型 text');
        $this->assertArrayNotHasKey('date', $params, '未设置 date 时参数中不出现该字段');
    }

    public function testFullParams(): void
    {
        $message = new PushMeMessage('内容', '标题');
        $message->setType('markdown')->setDate('2026-12-31 12:00:00');
        $params = $message->getParams();

        $this->assertSame('标题', $params['title']);
        $this->assertSame('markdown', $params['type']);
        $this->assertSame('2026-12-31 12:00:00', $params['date']);
    }

    public function testTypeMapping(): void
    {
        foreach (['markdown', 'html', 'url'] as $type) {
            $message = new PushMeMessage('内容');
            $message->setType($type);

            $this->assertSame($type, $message->getParams()['type']);
        }
    }

    public function testEmptyTitleFallsBackToDefault(): void
    {
        $message = new PushMeMessage('内容', '');

        $this->assertSame('新消息', $message->getTitle());
    }
}
