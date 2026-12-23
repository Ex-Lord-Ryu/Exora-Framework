<?php

declare(strict_types=1);

namespace Exora\Mail;

use Exora\Core\Application;
use Exora\Core\Log\LogManager;
use Exora\Core\ServiceProvider;
use Exora\Mail\Transport\LogTransport;
use Exora\Mail\Transport\SmtpTransport;
use Exora\Mail\Transport\Transport;

class MailServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Mailer::class, function (Application $app): Mailer {
            $address = (string) $app->config('mail.from.address', '');
            $name = (string) $app->config('mail.from.name', '');

            return new Mailer($this->transport($app), $address !== '' ? $address : null, $name !== '' ? $name : null);
        });

        $this->app->alias(Mailer::class, 'mailer');
    }

    protected function transport(Application $app): Transport
    {
        $driver = (string) $app->config('mail.driver', 'log');

        if ($driver === 'smtp') {
            $config = $app->config('mail.smtp', []);

            return new SmtpTransport(is_array($config) ? $config : []);
        }

        if ($driver === 'log') {
            $logs = $app->make('log');

            if (!$logs instanceof LogManager) {
                throw new MailException('The log manager is not available.');
            }

            return new LogTransport($logs->channel((string) $app->config('mail.log_channel', 'file')));
        }

        throw new MailException("Unknown mail driver [{$driver}].");
    }
}
