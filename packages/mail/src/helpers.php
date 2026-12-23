<?php

declare(strict_types=1);

use Exora\Core\Application;
use Exora\Mail\Mailer;

if (!function_exists('mailer')) {
    function mailer(): Mailer
    {
        $app = Application::getInstance();
        $mailer = $app !== null && $app->has(Mailer::class) ? $app->make(Mailer::class) : null;

        if (!$mailer instanceof Mailer) {
            throw new RuntimeException('Mail is not available. Register MailServiceProvider.');
        }

        return $mailer;
    }
}
