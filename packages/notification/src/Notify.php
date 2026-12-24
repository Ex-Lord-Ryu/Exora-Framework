<?php

declare(strict_types=1);

namespace Exora\Notification;

use Exora\Core\Application;
use Exora\Database\Orm\Model;
use Exora\Http\Client\Http;
use Exora\Mail\Mailer;
use Exora\Mail\Message;
use Exora\Queue\QueueManager;

/**
 *   notify($user, new OrderShipped($order));
 *   Notify::send($users, new Announcement('...'));
 */
class Notify
{
    /** @var list<array{notifiable: object, notification: Notification, channels: list<string>}>|null */
    private static ?array $faked = null;

    /**
     * @param object|iterable<object> $recipients
     */
    public static function send(object|iterable $recipients, Notification $notification): void
    {
        $recipients = $recipients instanceof Model || !is_iterable($recipients) ? [$recipients] : $recipients;
        $failure = null;

        foreach ($recipients as $notifiable) {
            $channels = $notification->via($notifiable);

            if (self::$faked !== null) {
                self::$faked[] = ['notifiable' => $notifiable, 'notification' => $notification, 'channels' => $channels];

                continue;
            }

            foreach ($channels as $channel) {
                // One broken channel or address must not stop the others.
                try {
                    if ($notification instanceof ShouldQueue) {
                        // A job per channel: a retry does not repeat the rest.
                        self::make(QueueManager::class)->dispatch(SendNotification::for($notifiable, $notification, $channel));
                    } else {
                        self::deliver($notifiable, $notification, $channel);
                    }
                } catch (\Throwable $e) {
                    $failure ??= $e;
                }
            }
        }

        if ($failure !== null) {
            throw $failure;
        }
    }

    public static function deliver(object $notifiable, Notification $notification, string $channel): void
    {
        match ($channel) {
            'mail' => self::mail($notifiable, $notification),
            'database' => (new DatabaseNotifications())->store($notifiable, $notification),
            'webhook' => self::webhook($notifiable, $notification),
            default => throw new NotificationException("Unknown notification channel [{$channel}]."),
        };
    }

    /**
     * In tests: nothing is sent, only remembered.
     */
    public static function fake(): void
    {
        self::$faked = [];
    }

    public static function reset(): void
    {
        self::$faked = null;
    }

    /**
     * What was "sent" since fake().
     *
     * @param class-string<Notification>|null $class
     *
     * @return list<array{notifiable: object, notification: Notification, channels: list<string>}>
     */
    public static function sent(?string $class = null): array
    {
        return array_values(array_filter(
            self::$faked ?? [],
            static fn (array $item): bool => $class === null || $item['notification'] instanceof $class,
        ));
    }

    private static function mail(object $notifiable, Notification $notification): void
    {
        $message = $notification->toMail($notifiable);

        if ($message->to === []) {
            $address = method_exists($notifiable, 'routeNotificationForMail')
                ? (string) $notifiable->routeNotificationForMail()
                : (string) ($notifiable->email ?? '');

            // Message::to() checks the address.
            $message->to = Message::to($address)->to;
        }

        self::make(Mailer::class)->send($message);
    }

    private static function webhook(object $notifiable, Notification $notification): void
    {
        $url = $notification->webhookUrl($notifiable);

        if ($url === '') {
            throw new NotificationException($notification::class . ' has no webhook address.');
        }

        Http::timeout(15)->post($url, $notification->toWebhook($notifiable))->throw();
    }

    /**
     * @template TService of object
     *
     * @param class-string<TService> $class
     *
     * @return TService
     */
    private static function make(string $class): object
    {
        $service = Application::getInstance()?->make($class);

        if (!$service instanceof $class) {
            throw new NotificationException("{$class} is not available.");
        }

        return $service;
    }
}
