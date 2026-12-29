<?php

declare(strict_types=1);

namespace Exora\Mail\Transport;

use Exora\Mail\Message;
use Psr\Log\LoggerInterface;

/**
 * Writes mail to the log instead of sending it, for development. The log then
 * holds links such as password resets: do not use this in production.
 */
class LogTransport implements Transport
{
    public function __construct(protected LoggerInterface $logger)
    {
    }

    public function send(Message $message): void
    {
        $this->logger->info(implode("\n", [
            'Mail (not sent, driver "log")',
            'From: ' . $message->fromAddress,
            'To: ' . implode(', ', $message->to),
            'Cc: ' . implode(', ', $message->cc),
            'Bcc: ' . implode(', ', $message->bcc),
            'Attachments: ' . implode(', ', array_column($message->attachments, 'name')),
            'Subject: ' . $message->subject,
            '',
            $message->text ?? $message->html ?? '',
        ]));
    }
}
