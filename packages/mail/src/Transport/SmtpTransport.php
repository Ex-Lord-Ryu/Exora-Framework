<?php

declare(strict_types=1);

namespace Exora\Mail\Transport;

use Exora\Mail\MailException;
use Exora\Mail\Message;

/**
 * Sends over SMTP. Config keys: host, port, username, password, timeout and
 * encryption: "tls" (STARTTLS, port 587), "ssl" (TLS from the start, port 465)
 * or "none". Certificates are always verified, and "tls" never falls back to
 * plain text.
 */
class SmtpTransport implements Transport
{
    /** @var resource|null */
    protected $socket = null;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(protected array $config)
    {
    }

    public function send(Message $message): void
    {
        if ($message->fromAddress === null || $message->to === []) {
            throw new MailException('A message needs a sender and a recipient.');
        }

        if ($message->text === null && $message->html === null) {
            throw new MailException('A message needs a text or HTML body.');
        }

        try {
            $this->open();
            $this->command('MAIL FROM:<' . $message->fromAddress . '>', 250);

            foreach ([...$message->to, ...$message->cc, ...$message->bcc] as $address) {
                $this->command('RCPT TO:<' . $address . '>', 250, 251);
            }

            $this->command('DATA', 354);
            $this->command($this->compose($message) . "\r\n.", 250);

            try {
                $this->command('QUIT', 221);
            } catch (MailException) {
                // The message is already accepted: failing now would send it again.
            }
        } finally {
            if (is_resource($this->socket)) {
                fclose($this->socket);
            }

            $this->socket = null;
        }
    }

    protected function open(): void
    {
        $host = (string) ($this->config['host'] ?? '127.0.0.1');
        $encryption = strtolower((string) ($this->config['encryption'] ?? 'tls'));
        $port = (int) ($this->config['port'] ?? ($encryption === 'ssl' ? 465 : 587));
        $timeout = (int) ($this->config['timeout'] ?? 10);

        if (!in_array($encryption, ['tls', 'ssl', 'none'], true)) {
            throw new MailException("Unknown mail encryption [{$encryption}].");
        }

        $socket = @stream_socket_client(
            ($encryption === 'ssl' ? 'ssl' : 'tcp') . "://{$host}:{$port}",
            $errno,
            $error,
            $timeout,
            STREAM_CLIENT_CONNECT,
            stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host]]),
        );

        if ($socket === false) {
            throw new MailException("Could not connect to mail server {$host}:{$port}: {$error}");
        }

        stream_set_timeout($socket, $timeout);
        $this->socket = $socket;
        $this->expect([220]);
        $extensions = $this->command('EHLO localhost', 250);

        if ($encryption === 'tls') {
            if (!str_contains($extensions, 'STARTTLS')) {
                throw new MailException('The mail server does not offer STARTTLS.');
            }

            $this->command('STARTTLS', 220);

            if (@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
                throw new MailException('Could not start TLS with the mail server.');
            }

            $this->command('EHLO localhost', 250);
        }

        $username = (string) ($this->config['username'] ?? '');

        if ($username !== '') {
            $secret = base64_encode("\0" . $username . "\0" . (string) ($this->config['password'] ?? ''));
            $this->command('AUTH PLAIN ' . $secret, 235);
        }
    }

    protected function compose(Message $message): string
    {
        $from = (string) $message->fromAddress;
        $domain = substr($from, (int) strrpos($from, '@') + 1);
        $name = $message->fromName;

        $headers = [
            'Date: ' . date(DATE_RFC2822),
            'From: ' . ($name === null || $name === '' ? $from : $this->encodeName($name) . ' <' . $from . '>'),
            'To: ' . implode(",\r\n ", $message->to),
            'Subject: ' . $this->encode($message->subject),
            'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
        ];

        // Bcc recipients are named in the envelope only.
        if ($message->cc !== []) {
            $headers[] = 'Cc: ' . implode(",\r\n ", $message->cc);
        }

        if ($message->replyTo !== null) {
            $headers[] = 'Reply-To: ' . $message->replyTo;
        }

        $parts = [];

        if ($message->text !== null) {
            $parts[] = $this->part('text/plain', $message->text);
        }

        if ($message->html !== null) {
            $parts[] = $this->part('text/html', $message->html);
        }

        $body = count($parts) === 1 ? $parts[0] : $this->multipart('alternative', $parts);

        if ($message->attachments !== []) {
            $body = $this->multipart('mixed', [$body, ...array_map(fn (array $file): string => $this->attachment($file), $message->attachments)]);
        }

        return implode("\r\n", $headers) . "\r\n" . $body;
    }

    /**
     * @param list<string> $parts
     */
    private function multipart(string $type, array $parts): string
    {
        $boundary = 'exora-' . bin2hex(random_bytes(12));

        return "Content-Type: multipart/{$type}; boundary=\"{$boundary}\"\r\n\r\n--{$boundary}\r\n"
            . implode("\r\n--{$boundary}\r\n", $parts) . "\r\n--{$boundary}--";
    }

    /**
     * @param array{name: string, type: string, data: string} $file
     */
    private function attachment(array $file): string
    {
        $ascii = (string) preg_replace('/[^\x20-\x7E]|["\\\\]/', '_', $file['name']);
        $name = "filename=\"{$ascii}\"";

        if ($ascii !== $file['name']) {
            $name .= "; filename*=UTF-8''" . rawurlencode($file['name']);
        }

        return "Content-Type: {$file['type']}\r\nContent-Disposition: attachment; {$name}\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . rtrim(chunk_split(base64_encode($file['data']), 76, "\r\n"));
    }

    /**
     * Base64 keeps every line short and never starts one with a dot, so the
     * body needs no escaping in DATA.
     */
    protected function part(string $type, string $body): string
    {
        $body = (string) preg_replace('/\r\n|\r|\n/', "\r\n", $body);

        return "Content-Type: {$type}; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . rtrim(chunk_split(base64_encode($body), 76, "\r\n"));
    }

    protected function encodeName(string $name): string
    {
        if (preg_match('/^[\x20-\x7E]*$/', $name) !== 1) {
            return $this->encode($name);
        }

        return '"' . addcslashes($name, '"\\') . '"';
    }

    /**
     * RFC 2047 encoded words for text outside ASCII.
     */
    protected function encode(string $value): string
    {
        if (preg_match('/^[\x20-\x7E]*$/', $value) === 1) {
            return $value;
        }

        $words = [];
        $chunk = '';

        foreach (preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $character) {
            if (strlen($chunk . $character) > 45) {
                $words[] = '=?UTF-8?B?' . base64_encode($chunk) . '?=';
                $chunk = '';
            }

            $chunk .= $character;
        }

        $words[] = '=?UTF-8?B?' . base64_encode($chunk) . '?=';

        return implode("\r\n ", $words);
    }

    protected function command(string $command, int ...$expected): string
    {
        if (!is_resource($this->socket) || fwrite($this->socket, $command . "\r\n") === false) {
            throw new MailException('Lost the connection to the mail server.');
        }

        return $this->expect(array_values($expected));
    }

    /**
     * @param list<int> $codes
     */
    protected function expect(array $codes): string
    {
        $reply = '';

        do {
            $line = is_resource($this->socket) ? fgets($this->socket, 1024) : false;

            if ($line === false) {
                throw new MailException('The mail server stopped responding.');
            }

            $reply .= $line;
        } while (($line[3] ?? ' ') === '-');

        if (!in_array((int) substr($reply, 0, 3), $codes, true)) {
            // Only the reply: the command may contain the password.
            throw new MailException('Mail server error: ' . trim($reply));
        }

        return $reply;
    }
}
