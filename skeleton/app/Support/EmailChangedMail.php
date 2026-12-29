<?php

namespace App\Support;

use Exora\Mail\MailException;
use Exora\Mail\Message;

/**
 * Tells the old address that the account moved, in case its owner did not do it.
 */
class EmailChangedMail
{
    public static function send(string $oldEmail, string $newEmail): void
    {
        $intro = __('The email address of your account was changed to :email.', ['email' => $newEmail]);
        $note = __('If this was not you, contact the site administrator at once.');

        try {
            mailer()->send(
                Message::to($oldEmail)
                    ->subject(__('Your email address was changed'))
                    ->text($intro . "\n\n" . $note)
                    ->html('<p>' . e($intro) . '</p><p>' . e($note) . '</p>'),
            );
        } catch (MailException $e) {
            logger()->error('Email change notice could not be sent: ' . $e->getMessage());
        }
    }
}
