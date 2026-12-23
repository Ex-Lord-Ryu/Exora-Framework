<?php

declare(strict_types=1);

namespace App\Jobs;

use Exora\Queue\Job;

class SendWelcomeEmailJob extends Job
{
    public int $tries = 3;

    public int $backoff = 5;

    public function __construct(public string $email = 'user@example.test')
    {
    }

    public function handle(): void
    {
        // In a real app: send an email. Here we only record the run in cache.
        cache()->increment('welcome_emails_sent');
        cache()->put('last_welcome_email', $this->email, 3600);
    }
}
