<?php

namespace App\Http\Controllers\Auth;

use App\Support\ActivityLog;
use App\Support\VerificationMail;
use Exora\Auth\AuthManager;
use Exora\Auth\EmailVerification;
use Exora\Auth\RateLimiter;
use Exora\Http\Request;
use Exora\Http\Response;
use Exora\View\View;

class EmailVerificationController extends AuthController
{
    public function __construct(
        AuthManager $auth,
        RateLimiter $limiter,
        protected EmailVerification $verification,
    ) {
        parent::__construct($auth, $limiter);
    }

    public function notice(): View|Response
    {
        $user = $this->guard()->user();

        if ($user === null || !$this->verification->enabled() || $this->verification->isVerified($user)) {
            return Response::redirect((string) config('auth.home', '/'));
        }

        return view('auth.verify', ['email' => $user->email]);
    }

    public function resend(): Response
    {
        $user = $this->guard()->user();

        if ($user === null || !$this->verification->enabled() || $this->verification->isVerified($user)) {
            return Response::redirect((string) config('auth.home', '/'));
        }

        $this->throttle('verify|' . $user->getAuthIdentifier(), 3, 600);

        session()->flash('status', VerificationMail::send($this->verification, (string) $user->email)
            ? __('A new link has been sent.')
            : __('The email could not be sent. Try again later.'));

        return Response::redirect('/email/verify');
    }

    /**
     * The link only counts for whoever is signed in to the account, so nobody
     * can be tricked into confirming an account someone else made with their
     * address.
     */
    public function confirm(Request $request, string $token): Response
    {
        $user = $this->guard()->user();

        if ($user === null) {
            session()->flash('status', __('Log in first, then open the link in the email again.'));

            return Response::redirect('/login');
        }

        $this->throttle('verify-link|' . $request->ip(), 10, 300);

        if (!$this->verification->verify($user, $token)) {
            session()->flash('status', __('This link is invalid or has expired. Request a new one.'));

            return Response::redirect('/email/verify');
        }

        ActivityLog::record($user->getAuthIdentifier(), 'email_verified', $request);
        session()->flash('status', __('Your email address is verified.'));

        return Response::redirect((string) config('auth.home', '/'));
    }
}
