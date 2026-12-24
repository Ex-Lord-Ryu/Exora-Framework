<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Support\ActivityLog;
use Exora\Auth\AuthManager;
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

        // Jawabannya selalu sama, terdaftar atau tidak. Batas per alamat
        // mencegah kotak masuk orang lain dibanjiri.
        if ($this->limiter->hit('forgot-mail|' . $email, 900) <= 3) {
            $this->sendLink($email);
        }

        // Mengirim email butuh waktu; tanpa jeda ini lamanya jawaban
        // memberi tahu email mana yang terdaftar.
        $wait = (float) config('auth.reset_response_seconds', 2) - (microtime(true) - $started);
        usleep((int) max(0, $wait * 1000000));

        session()->flash('status', __('Jika email itu terdaftar, tautan untuk mengatur ulang password sudah dikirim.'));

        return Response::redirect('/forgot-password');
    }

    public function form(Request $request, string $token): View
    {
        return view('auth.reset', ['token' => $token, 'email' => $this->inputEmail($request)]);
    }

    public function update(Request $request): Response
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
                'password' => 'required|string|min:8|max:200|confirmed',
            ],
        );

        $user = $this->users()->retrieveByCredentials(['email' => $data['email']]);

        if ($user === null || !$this->tokens->consume((string) $data['email'], (string) $data['token'])) {
            $this->fail('email', __('Tautan ini tidak berlaku atau sudah kedaluwarsa. Minta tautan baru.'));
        }

        $this->users()->updatePassword($user, (string) $data['password']);
        ActivityLog::record($user->getAuthIdentifier(), 'password_reset', $request);
        session()->flash('status', __('Password sudah diganti. Silakan masuk.'));

        return Response::redirect('/login');
    }

    protected function sendLink(string $email): void
    {
        if ($this->users()->retrieveByCredentials(['email' => $email]) === null) {
            return;
        }

        $link = rtrim((string) config('app.url'), '/') . '/reset-password/' . $this->tokens->issue($email)
            . '?email=' . rawurlencode($email);
        $intro = __('Kami menerima permintaan untuk mengatur ulang password akun Anda.');
        $note = __('Tautan berlaku :minutes menit. Abaikan email ini bila Anda tidak memintanya.', [
            'minutes' => $this->tokens->lifetimeInMinutes(),
        ]);

        try {
            mailer()->send(
                Message::to($email)
                    ->subject(__('Atur ulang password'))
                    ->text($intro . "\n\n" . $link . "\n\n" . $note)
                    ->html('<p>' . e($intro) . '</p><p><a href="' . e($link) . '">' . e(__('Atur ulang password')) . '</a></p><p>' . e($note) . '</p>'),
            );
        } catch (MailException $e) {
            // Tidak ditampilkan: pesan gagal akan membocorkan email mana yang terdaftar.
            logger()->error('Email reset password gagal dikirim: ' . $e->getMessage());
        }
    }
}
