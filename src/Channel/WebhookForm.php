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

use Pusher\Pusher;

/**
 * Webhook（POST 表单）
 */
class WebhookForm extends AbstractWebhook
{
    protected string $method = Pusher::METHOD_POST;
}
