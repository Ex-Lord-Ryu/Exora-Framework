<?php

declare(strict_types=1);

use Exora\Notification\Notification;
use Exora\Notification\Notify;

if (!function_exists('notify')) {
    /**
     * @param object|iterable<object> $recipients
     */
    function notify(object|iterable $recipients, Notification $notification): void
    {
        Notify::send($recipients, $notification);
    }
}
