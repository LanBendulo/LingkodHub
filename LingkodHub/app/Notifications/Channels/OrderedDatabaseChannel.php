<?php

namespace App\Notifications\Channels;

use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Laravel's database channel, but each row gets a time-ordered UUID (v7) instead of a
 * random one, so notifications sent in the same second still list in the order they were sent.
 */
class OrderedDatabaseChannel extends DatabaseChannel
{
    protected function buildPayload($notifiable, Notification $notification)
    {
        return ['id' => (string) Str::uuid7()] + parent::buildPayload($notifiable, $notification);
    }
}
