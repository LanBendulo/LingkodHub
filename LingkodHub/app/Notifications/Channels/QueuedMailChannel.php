<?php

namespace App\Notifications\Channels;

use App\Jobs\SendNotificationEmail;
use App\Notifications\AppNotification;

/**
 * Emails an in-app notification in the background: the request that caused it doesn't wait for the mail server.
 * Only plain data goes into the queue (the user id and the notification's title, message and link), and only once
 * the database changes that caused it are saved.
 */
class QueuedMailChannel
{
    public function send(object $notifiable, AppNotification $notification): void
    {
        SendNotificationEmail::dispatch($notifiable->getKey(), $notification->toArray($notifiable))->afterCommit();
    }
}
