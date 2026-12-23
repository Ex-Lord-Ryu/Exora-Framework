<?php

declare(strict_types=1);

namespace Exora\Mail\Transport;

use Exora\Mail\Message;

interface Transport
{
    /**
     * @throws \Exora\Mail\MailException when the message could not be handed over
     */
    public function send(Message $message): void;
}
