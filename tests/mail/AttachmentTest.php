<?php

declare(strict_types=1);

namespace Exora\Tests\Mail;

use Exora\Mail\MailException;
use Exora\Mail\Message;
use Exora\Mail\Transport\SmtpTransport;
use PHPUnit\Framework\TestCase;

class AttachmentTest extends TestCase
{
    public function test_cc_is_named_bcc_is_not_and_files_are_attached(): void
    {
        $message = Message::to('a@example.com')->from('me@example.com')->cc('b@example.com')->bcc('secret@example.com')
            ->subject('Invoice')->text('See attached')->html('<p>See attached</p>')
            ->attachData('%PDF-1.4', 'faktur "1" é.pdf', 'application/pdf');

        $transport = new class ([]) extends SmtpTransport {
            public function source(Message $message): string
            {
                return $this->compose($message);
            }
        };
        $source = $transport->source($message);

        $this->assertStringContainsString('Cc: b@example.com', $source);
        $this->assertStringNotContainsString('secret@example.com', $source);
        $this->assertStringContainsString('multipart/mixed', $source);
        $this->assertStringContainsString('multipart/alternative', $source);
        $this->assertStringContainsString('filename="faktur _1_ __.pdf"; filename*=UTF-8\'\'faktur%20%221%22%20%C3%A9.pdf', $source);
        $this->assertStringContainsString(base64_encode('%PDF-1.4'), $source);
    }

    public function test_bad_names_and_missing_files_are_refused(): void
    {
        foreach ([
            static fn () => Message::to('a@example.com')->attachData('x', "a\r\nBcc: x@y.z"),
            static fn () => Message::to('a@example.com')->attachData('x', 'a', "text/plain\r\nX: 1"),
            static fn () => Message::to('a@example.com')->attach(__DIR__ . '/missing.pdf'),
            static fn () => Message::to('a@example.com')->cc("x@y.z\r\n"),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('No exception.');
            } catch (MailException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
