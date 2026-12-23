<?php

declare(strict_types=1);

namespace Exora\Mail;

use Exora\Mail\Transport\Transport;

class Mailer
{
    public function __construct(
        protected Transport $transport,
        protected ?string $fromAddress = null,
        protected ?string $fromName = null,
    ) {
    }

    public function send(Message $message): void
    {
        if ($message->fromAddress === null && $this->fromAddress !== null) {
            $message = (clone $message)->from($this->fromAddress, $this->fromName);
        }

        $this->transport->send($message);
    }

    public function getTransport(): Transport
    {
        return $this->transport;
    }
}
