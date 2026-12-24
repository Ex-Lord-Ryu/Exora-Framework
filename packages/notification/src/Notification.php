<?php

declare(strict_types=1);

namespace Exora\Notification;

use Exora\Mail\Message;

/**
 * One piece of news, sent by the channels it names. Add the method of each
 * channel used: toMail(), toDatabase(), toWebhook().
 *
 * Implement ShouldQueue to send it from the queue. Keep its properties plain
 * values then: it is stored in the jobs table.
 */
abstract class Notification
{
    /**
     * "mail", "database", and/or "webhook".
     *
     * @return list<string>
     */
    abstract public function via(object $notifiable): array;

    /**
     * Without an address it goes to the recipient's own.
     */
    public function toMail(object $notifiable): Message
    {
        throw new NotificationException(static::class . ' has no toMail().');
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        throw new NotificationException(static::class . ' has no toDatabase().');
    }

    /**
     * Sent as JSON, for example ['text' => ...] for a chat room.
     *
     * @return array<string, mixed>
     */
    public function toWebhook(object $notifiable): array
    {
        throw new NotificationException(static::class . ' has no toWebhook().');
    }

    /**
     * Where toWebhook() goes. Recipients may have routeNotificationForWebhook().
     */
    public function webhookUrl(object $notifiable): string
    {
        return method_exists($notifiable, 'routeNotificationForWebhook')
            ? (string) $notifiable->routeNotificationForWebhook()
            : '';
    }
}
