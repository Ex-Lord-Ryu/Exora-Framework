<?php

declare(strict_types=1);

namespace Exora\Tests\Mail;

use Exora\Core\Application;
use Exora\Mail\Mailer;
use Exora\Mail\MailException;
use Exora\Mail\MailServiceProvider;
use Exora\Mail\Message;
use Exora\Mail\Transport\SmtpTransport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MailTest extends TestCase
{
    protected function tearDown(): void
    {
        Application::setInstance(null);
    }

    public function test_log_driver_writes_the_message_to_the_log(): void
    {
        $logs = sys_get_temp_dir() . '/exora-mail-' . uniqid();
        $app = new Application(sys_get_temp_dir());
        $app->instance('config', new \Exora\Core\Config\Repository([
            'logging' => ['default' => 'file', 'channels' => ['file' => ['path' => $logs]]],
            'mail' => ['driver' => 'log', 'from' => ['address' => 'app@example.test', 'name' => 'App']],
        ]));
        $app->registerProviders(MailServiceProvider::class);
        $mailer = $app->make(Mailer::class);
        $this->assertInstanceOf(Mailer::class, $mailer);

        $mailer->send(Message::to('budi@example.test')->subject('Atur ulang')->text('Buka https://app.test/reset/abc'));

        $files = glob($logs . '/*.log') ?: [];
        $log = (string) file_get_contents($files[0]);
        array_map('unlink', $files);
        rmdir($logs);
        $this->assertStringContainsString('budi@example.test', $log);
        $this->assertStringContainsString('app@example.test', $log);
        $this->assertStringContainsString('https://app.test/reset/abc', $log);
    }

    #[DataProvider('injections')]
    public function test_header_injection_is_refused(\Closure $build): void
    {
        $this->expectException(MailException::class);
        $build();
    }

    /**
     * @return array<string, array{0: \Closure}>
     */
    public static function injections(): array
    {
        return [
            'address' => [fn () => Message::to("a@b.test\r\nBcc: x@y.test")],
            'angle' => [fn () => Message::to('a@b.test> RCPT TO:<x@y.test')],
            'subject' => [fn () => Message::to('a@b.test')->subject("Hi\nBcc: x@y.test")],
            'name' => [fn () => Message::to('a@b.test')->from('a@b.test', "A\r\nB")],
            'reply-to' => [fn () => Message::to('a@b.test')->replyTo('not-an-address')],
        ];
    }

    public function test_smtp_sends_an_authenticated_multipart_message(): void
    {
        $transcript = $this->deliver(
            ['username' => 'user', 'password' => 'p4ss', 'encryption' => 'none'],
            Message::to('budi@example.test')->from('app@example.test', 'Aplikasi "Ku"')->subject('Selamat datang, Budi ✓')->text(".titik di awal\nbaris dua")->html('<p>Halo</p>'),
        );

        $this->assertStringContainsString('AUTH PLAIN ' . base64_encode("\0user\0p4ss"), $transcript);
        $this->assertStringContainsString('MAIL FROM:<app@example.test>', $transcript);
        $this->assertStringContainsString('RCPT TO:<budi@example.test>', $transcript);
        $this->assertStringContainsString('Subject: =?UTF-8?B?', $transcript);
        $this->assertStringContainsString('multipart/alternative', $transcript);
        $this->assertStringContainsString(base64_encode(".titik di awal\r\nbaris dua"), $transcript);
        $this->assertStringContainsString(base64_encode('<p>Halo</p>'), $transcript);
        $this->assertStringContainsString("\n.\n", $transcript);
        $this->assertStringContainsString('QUIT', $transcript);
    }

    public function test_smtp_reports_a_rejected_recipient(): void
    {
        $this->expectException(MailException::class);
        $this->expectExceptionMessage('550');
        $this->deliver(['encryption' => 'none'], Message::to('reject@example.test')->from('app@example.test')->subject('x')->text('x'));
    }

    public function test_smtp_will_not_fall_back_to_plain_text(): void
    {
        $this->expectException(MailException::class);
        $this->expectExceptionMessage('STARTTLS');
        $this->deliver(['encryption' => 'tls'], Message::to('a@example.test')->from('app@example.test')->subject('x')->text('x'));
    }

    public function test_message_without_sender_or_body_is_refused(): void
    {
        $this->expectException(MailException::class);
        (new SmtpTransport([]))->send(Message::to('a@example.test')->subject('x'));
    }

    public function testAMessageTheServerTookIsNotReportedFailedWhenQuitIs(): void
    {
        $message = Message::to('a@example.test')->from('hangup@example.test')->subject('x')->text('y');

        // A failure here would send the queued mail a second time.
        $transcript = $this->deliver(['encryption' => 'none'], $message);

        self::assertStringContainsString('QUIT', $transcript);
    }

    /**
     * Send through a minimal SMTP server in a child process.
     *
     * @param array<string, mixed> $config
     */
    private function deliver(array $config, Message $message): string
    {
        $out = (string) tempnam(sys_get_temp_dir(), 'smtp');
        $process = proc_open([PHP_BINARY, __DIR__ . '/fake-smtp.php', $out], [1 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($process);
        $port = (int) fgets($pipes[1]);

        try {
            (new SmtpTransport(['host' => '127.0.0.1', 'port' => $port, 'timeout' => 5, ...$config]))->send($message);
        } finally {
            fclose($pipes[1]);
            proc_close($process);
            $transcript = (string) file_get_contents($out);
            unlink($out);
        }

        return $transcript;
    }
}
