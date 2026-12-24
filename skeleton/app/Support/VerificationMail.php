<?php

namespace App\Support;

use Exora\Auth\EmailVerification;
use Exora\Mail\MailException;
use Exora\Mail\Message;

/**
 * The message with the link that confirms an e-mail address.
 */
class VerificationMail
{
    /**
     * False when it could not be sent; the reason is in the log.
     */
    public static function send(EmailVerification $verification, string $email): bool
    {
        $link = rtrim((string) config('app.url'), '/') . '/email/verify/' . $verification->issue($email);
        $intro = __('Confirm that this email address is yours by opening the link below.');
        $note = __('The link works for :minutes minutes. Ignore this email if you did not create an account.', [
            'minutes' => $verification->lifetimeInMinutes(),
        ]);

        try {
            mailer()->send(
                Message::to($email)
                    ->subject(__('Verify your email'))
                    ->text($intro . "\n\n" . $link . "\n\n" . $note)
                    ->html('<p>' . e($intro) . '</p><p><a href="' . e($link) . '">' . e(__('Verify your email')) . '</a></p><p>' . e($note) . '</p>'),
            );
        } catch (MailException $e) {
            logger()->error('Verification email could not be sent: ' . $e->getMessage());

            return false;
        }

        return true;
    }
}
