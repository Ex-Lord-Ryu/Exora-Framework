<?php

namespace App\Http\Controllers\Auth;

use App\Support\ActivityLog;
use App\Support\SocialAccounts;
use Exora\Auth\Authenticatable;
use Exora\Auth\AuthManager;
use Exora\Auth\OAuth\OAuthException;
use Exora\Auth\OAuth\OAuthUser;
use Exora\Auth\OAuth\SocialLogin;
use Exora\Auth\RateLimiter;
use Exora\Auth\TwoFactor;
use Exora\Http\Exception\NotFoundHttpException;
use Exora\Http\Request;
use Exora\Http\Response;

/**
 * Sign in with Google or GitHub, and connect them to an account.
 *
 * An email address alone never opens an existing account: it is joined only
 * when this app has verified that address too.
 */
class SocialController extends AuthController
{
    public function __construct(
        AuthManager $auth,
        RateLimiter $limiter,
        protected SocialLogin $social,
        protected TwoFactor $twoFactor,
    ) {
        parent::__construct($auth, $limiter);
    }

    public function redirect(string $provider): Response
    {
        $this->known($provider);

        return $this->guard()->check()
            ? Response::redirect((string) config('auth.home', '/'))
            : Response::redirect($this->social->begin($provider));
    }

    /**
     * From the security page: the password is asked first, so someone at an
     * unlocked computer cannot add their own account.
     */
    public function connect(Request $request, string $provider): Response
    {
        $this->known($provider);
        $user = $this->guard()->user() ?? throw new NotFoundHttpException();
        $field = 'connect_password';
        $this->throttle('confirm|' . $user->getAuthIdentifier(), 5, 60, $field);
        validate([$field => $request->input($field)], [$field => 'required|string|current_password'], [], [$field => 'password']);

        return Response::redirect($this->social->begin($provider, ['connect' => (string) $user->getAuthIdentifier()]));
    }

    public function disconnect(Request $request, string $provider): Response
    {
        $user = $this->guard()->user() ?? throw new NotFoundHttpException();
        $field = 'disconnect_password';
        $this->throttle('confirm|' . $user->getAuthIdentifier(), 5, 60, $field);
        validate([$field => $request->input($field)], [$field => 'required|string|current_password'], [], [$field => 'password']);

        SocialAccounts::disconnect($user->getAuthIdentifier(), $provider);
        ActivityLog::record($user->getAuthIdentifier(), 'social_off', $request);

        return $this->to('/account/security', __('Disconnected.'));
    }

    public function callback(Request $request, string $provider): Response
    {
        $this->known($provider);
        $signedIn = $this->guard()->user();
        $back = $signedIn === null ? '/login' : '/account/security';

        if ($this->limiter->hit('oauth|' . $request->ip(), 60) > 20) {
            return $this->to($back, __('Too many attempts. Try again in :seconds seconds.', ['seconds' => $this->limiter->availableIn('oauth|' . $request->ip())]));
        }

        try {
            $who = $this->social->finish($provider, $request->query());
        } catch (OAuthException $e) {
            logger()->warning($e->getMessage());

            return $this->to($back, __('Signing in with :service did not work. Please try again.', ['service' => $this->social->label($provider)]));
        }

        if ($signedIn !== null) {
            return $this->attach($request, $signedIn, $who);
        }

        $id = SocialAccounts::userId($who->provider, $who->id);
        $user = $id === null ? null : $this->users()->retrieveById($id);

        return $user !== null ? $this->signIn($request, $user) : $this->firstTime($request, $who);
    }

    private function firstTime(Request $request, OAuthUser $who): Response
    {
        $service = $this->social->label($who->provider);

        if ($who->email === null) {
            return $this->to('/login', __(':service did not give a verified email address.', ['service' => $service]));
        }

        $user = $this->users()->retrieveByCredentials(['email' => $who->email]);

        // Someone else may have registered this address without owning it.
        if ($user !== null && $user->email_verified_at === null) {
            return $this->to('/login', __('There is already an account with this email. Log in with your password, then connect :service on the Security page.', ['service' => $service]));
        }

        if ($user === null) {
            $user = $this->users()->create([
                'name' => $who->name,
                'email' => $who->email,
                // Nobody knows it; "Forgot your password?" sets a real one.
                'password' => bin2hex(random_bytes(32)),
                'email_verified_at' => date('Y-m-d H:i:s'),
            ]);
            ActivityLog::record($user->getAuthIdentifier(), 'registered', $request);
        }

        SocialAccounts::connect($user->getAuthIdentifier(), $who->provider, $who->id);

        return $this->signIn($request, $user);
    }

    private function attach(Request $request, Authenticatable $user, OAuthUser $who): Response
    {
        $id = (string) $user->getAuthIdentifier();
        $owner = SocialAccounts::userId($who->provider, $who->id);

        // Only the person who asked on the security page, not whoever is signed in now.
        if (($who->context['connect'] ?? null) !== $id) {
            return Response::redirect('/account/security');
        }

        if ($owner !== null && (string) $owner !== $id) {
            return $this->to('/account/security', __('That :service account is connected to another user.', ['service' => $this->social->label($who->provider)]));
        }

        SocialAccounts::connect($id, $who->provider, $who->id);
        ActivityLog::record($id, 'social_on', $request);

        return $this->to('/account/security', __('Connected.'));
    }

    private function signIn(Request $request, Authenticatable $user): Response
    {
        // Two-factor authentication applies here as well.
        if ($this->twoFactor->enabled($user)) {
            session()->regenerate();
            TwoFactorChallengeController::begin($user, false);

            return Response::redirect('/two-factor');
        }

        $this->guard()->login($user);
        ActivityLog::record($user->getAuthIdentifier(), 'login', $request);

        return Response::redirect((string) config('auth.home', '/'));
    }

    private function known(string $provider): void
    {
        if (!isset($this->social->enabled()[$provider])) {
            throw new NotFoundHttpException();
        }
    }

    private function to(string $path, string $message): Response
    {
        session()->flash('status', $message);

        return Response::redirect($path);
    }
}
