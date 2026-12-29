<?php

namespace App\Http\Controllers\Auth;

use App\Support\ActivityLog;
use App\Support\SocialAccounts;
use Exora\Auth\AuthManager;
use Exora\Auth\EmailVerification;
use Exora\Auth\PasswordResetTokens;
use Exora\Auth\RateLimiter;
use Exora\Http\Request;
use Exora\Http\Response;
use Exora\Mail\MailException;
use Exora\Mail\Message;
use Exora\View\View;

class PasswordResetController extends AuthController
{
    public function __construct(
        AuthManager $auth,
        RateLimiter $limiter,
        protected PasswordResetTokens $tokens,
    ) {
        parent::__construct($auth, $limiter);
    }

    public function request(): View
    {
        return view('auth.forgot');
    }

    public function email(Request $request): Response
    {
        $started = microtime(true);
        $email = $this->inputEmail($request);
        validate(['email' => $email], ['email' => 'required|email|max:255']);
        $this->throttle('forgot|' . $request->ip(), 5, 300);

        // The answer is the same whether registered or not. A limit per address
        // keeps someone else's inbox from being flooded.
        if ($this->limiter->hit('forgot-mail|' . $email, 900) <= 3) {
            $this->sendLink($email);
        }

        // Sending mail takes time; without this pause the response time
        // would reveal which emails are registered.
        $wait = (float) config('auth.reset_response_seconds', 2) - (microtime(true) - $started);
        usleep((int) max(0, $wait * 1000000));

        session()->flash('status', __('If that email is registered, a password reset link has been sent.'));

        return Response::redirect('/forgot-password');
    }

    public function form(Request $request, string $token): View
    {
        return view('auth.reset', ['token' => $token, 'email' => $this->inputEmail($request)]);
    }

    public function update(Request $request, EmailVerification $verification): Response
    {
        $this->throttle('reset|' . $request->ip(), 10, 300);

        $data = validate(
            [
                'token' => $request->input('token'),
                'email' => $this->inputEmail($request),
                'password' => $request->input('password'),
                'password_confirmation' => $request->input('password_confirmation'),
            ],
            [
                'token' => 'required|string',
                'email' => 'required|email',
                'password' => 'required|string|min:8|max:200|confirmed|uncommon_password',
            ],
        );

        $user = $this->users()->retrieveByCredentials(['email' => $data['email']]);

        if ($user === null || !$this->tokens->consume((string) $data['email'], (string) $data['token'])) {
            $this->fail('email', __('This link is invalid or has expired. Request a new one.'));
        }

        $this->users()->updatePassword($user, (string) $data['password']);
        $this->limiter->clear('login-account|' . $data['email']);
        // Connected sign-ins end with the old password; a verified address joins again.
        SocialAccounts::forget($user->getAuthIdentifier());
        // The link came by email, so the address is theirs.
        $verification->markVerified($user);
        ActivityLog::record($user->getAuthIdentifier(), 'password_reset', $request);
        session()->flash('status', __('Your password has been changed. Please log in.'));

        return Response::redirect('/login');
    }

    protected function sendLink(string $email): void
    {
        if ($this->users()->retrieveByCredentials(['email' => $email]) === null) {
            return;
        }

        $link = rtrim((string) config('app.url'), '/') . '/reset-password/' . $this->tokens->issue($email)
            . '?email=' . rawurlencode($email);
        $intro = __('We received a request to reset the password of your account.');
        $note = __('The link works for :minutes minutes. Ignore this email if you did not ask for it.', [
            'minutes' => $this->tokens->lifetimeInMinutes(),
        ]);

        try {
            mailer()->send(
                Message::to($email)
                    ->subject(__('Reset password'))
                    ->text($intro . "\n\n" . $link . "\n\n" . $note)
                    ->html('<p>' . e($intro) . '</p><p><a href="' . e($link) . '">' . e(__('Reset password')) . '</a></p><p>' . e($note) . '</p>'),
            );
        } catch (MailException $e) {
            // Not shown: a failure message would reveal which emails are registered.
            logger()->error('Password reset email could not be sent: ' . $e->getMessage());
        }
    }
}
