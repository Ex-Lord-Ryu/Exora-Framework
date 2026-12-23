<?php

declare(strict_types=1);

namespace Exora\Mail;

/**
 * An outgoing e-mail. Addresses, names and the subject are checked as they are
 * set, so user input cannot add headers or recipients.
 */
class Message
{
    /** @var list<string> */
    public array $to = [];

    public ?string $fromAddress = null;

    public ?string $fromName = null;

    public ?string $replyTo = null;

    public string $subject = '';

    public ?string $text = null;

    public ?string $html = null;

    public static function to(string ...$addresses): self
    {
        $message = new self();

        foreach ($addresses as $address) {
            $message->to[] = self::address($address);
        }

        return $message;
    }

    public function from(string $address, ?string $name = null): static
    {
        $this->fromAddress = self::address($address);
        $this->fromName = $name === null ? null : self::line($name);

        return $this;
    }

    public function replyTo(string $address): static
    {
        $this->replyTo = self::address($address);

        return $this;
    }

    public function subject(string $subject): static
    {
        $this->subject = self::line($subject);

        return $this;
    }

    public function text(string $text): static
    {
        $this->text = $text;

        return $this;
    }

    public function html(string $html): static
    {
        $this->html = $html;

        return $this;
    }

    private static function address(string $address): string
    {
        if (filter_var($address, FILTER_VALIDATE_EMAIL) === false || strpbrk($address, "<>\r\n\0") !== false) {
            throw new MailException('Invalid e-mail address.');
        }

        return $address;
    }

    private static function line(string $value): string
    {
        if (strpbrk($value, "\r\n\0") !== false) {
            throw new MailException('Mail headers cannot contain line breaks.');
        }

        return $value;
    }
}
