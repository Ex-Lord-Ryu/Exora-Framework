<?php

namespace App\Http\Controllers\Auth;

use App\Support\ActivityLog;
use Exora\Auth\Authenticatable;
use Exora\Auth\AuthManager;
use Exora\Auth\RateLimiter;
use Exora\Auth\TwoFactor;
use Exora\Http\Request;
use Exora\Http\Response;
use Exora\View\View;

/**
 * The second step of a login: the password was right, now the code.
 */
class TwoFactorChallengeController extends AuthController
{
    private const KEY = 'two_factor_login';

    /** Seconds to type the code before the password is asked again. */
    private const SECONDS = 300;

    public function __construct(
        AuthManager $auth,
        RateLimiter $limiter,
        protected TwoFactor $twoFactor,
    ) {
        parent::__construct($auth, $limiter);
    }

    public static function begin(Authenticatable $user, bool $remember): void
    {
        session()->put(self::KEY, [
            'id' => $user->getAuthIdentifier(),
            'password' => hash('sha256', $user->getAuthPassword()),
            'remember' => $remember,
            'expires' => time() + self::SECONDS,
        ]);
    }

    public function show(): View|Response
    {
        return $this->waiting() === null ? Response::redirect('/login') : view('auth.two-factor');
    }

    public function store(Request $request): Response
    {
        $user = $this->waiting();

        if ($user === null) {
            return Response::redirect('/login');
        }

        // Per account, whatever address the guesses come from.
        $key = 'two-factor|' . $user->getAuthIdentifier();
        $this->throttle($key, 5, 300, 'code');

        $code = $request->input('code');

        if (!is_string($code) || !$this->twoFactor->verify($user, $code)) {
            $this->fail('code', __('That code is not right. Try the newest one.'));
        }

        $this->limiter->clear($key);
        $remember = (bool) (session()->pull(self::KEY)['remember'] ?? false);
        $this->guard()->login($user, $remember);
        ActivityLog::record($user->getAuthIdentifier(), 'login', $request);

        return Response::redirect((string) config('auth.home', '/'));
    }

    private function waiting(): ?Authenticatable
    {
        $pending = session()->get(self::KEY);

        if (!is_array($pending) || $pending['expires'] < time()) {
            return null;
        }

        $user = $this->users()->retrieveById($pending['id']);

        // A password changed in the meantime ends this half-done login too.
        return $user !== null && hash_equals($pending['password'], hash('sha256', $user->getAuthPassword())) ? $user : null;
    }
}
