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

    /** @var list<string> */
    public array $cc = [];

    /** @var list<string> */
    public array $bcc = [];

    /** @var list<array{name: string, type: string, data: string}> */
    public array $attachments = [];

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

    public function cc(string ...$addresses): static
    {
        foreach ($addresses as $address) {
            $this->cc[] = self::address($address);
        }

        return $this;
    }

    /**
     * Receives the message without the others seeing it.
     */
    public function bcc(string ...$addresses): static
    {
        foreach ($addresses as $address) {
            $this->bcc[] = self::address($address);
        }

        return $this;
    }

    /**
     * Attach a file. Never pass a path that came from a request.
     */
    public function attach(string $path, ?string $name = null, ?string $type = null): static
    {
        $data = is_file($path) ? file_get_contents($path) : false;

        if ($data === false) {
            throw new MailException("Attachment [{$path}] cannot be read.");
        }

        $type ??= (new \finfo(FILEINFO_MIME_TYPE))->buffer($data) ?: 'application/octet-stream';

        return $this->attachData($data, $name ?? basename($path), $type);
    }

    /**
     * Attach content made in memory, such as a PDF.
     */
    public function attachData(string $data, string $name, string $type = 'application/octet-stream'): static
    {
        if (preg_match('~^[A-Za-z0-9.+-]+/[A-Za-z0-9.+-]+$~D', $type) !== 1) {
            throw new MailException('Invalid attachment type.');
        }

        $this->attachments[] = ['name' => self::line($name), 'type' => $type, 'data' => $data];

        return $this;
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
