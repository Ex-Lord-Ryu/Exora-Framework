<?php

namespace App\Http\Controllers\Account;

use App\Support\ActivityLog;
use Exora\Auth\AuthManager;
use Exora\Auth\RateLimiter;
use Exora\Auth\Totp;
use Exora\Auth\TwoFactor;
use Exora\Http\Request;
use Exora\Http\Response;
use Exora\Pdf\QrCode;
use Exora\View\View;

class TwoFactorController extends AccountController
{
    public function __construct(
        AuthManager $auth,
        RateLimiter $limiter,
        protected TwoFactor $twoFactor,
    ) {
        parent::__construct($auth, $limiter);
    }

    public function start(Request $request): Response
    {
        if (!$this->twoFactor->available() || $this->twoFactor->enabled($this->user())) {
            return Response::redirect('/account/security');
        }

        $this->confirmPassword($request, 'two_factor_password');

        // Devices signed in without a code are signed out.
        $this->replaceHash($request, (string) $request->input('two_factor_password'));
        $this->twoFactor->setUp($this->user());

        return Response::redirect('/account/two-factor');
    }

    public function show(): View|Response
    {
        $secret = $this->twoFactor->pendingSecret($this->user());

        if ($secret === null) {
            return Response::redirect('/account/security');
        }

        $uri = Totp::uri($secret, (string) $this->user()->email, (string) config('app.name', 'Exora'));

        return view('account.two-factor', ['qr' => QrCode::svg($uri), 'secret' => trim(chunk_split($secret, 4, ' '))]);
    }

    public function confirm(Request $request): Response
    {
        $key = 'two-factor-setup|' . $this->user()->getAuthIdentifier();
        $this->throttle($key, 10, 300, 'code');
        $codes = $this->twoFactor->confirm($this->user(), (string) $request->input('code'));

        if ($codes === null) {
            $this->fail('code', __('That code is not right. Try the newest one.'));
        }

        ActivityLog::record($this->user()->getAuthIdentifier(), 'two_factor_on', $request);
        session()->flash('backup_codes', $codes);

        return $this->back('/account/security', __('Two-factor authentication is on.'));
    }

    public function codes(Request $request): Response
    {
        $this->confirmPassword($request, 'codes_password');

        if (!$this->twoFactor->enabled($this->user())) {
            return Response::redirect('/account/security');
        }

        session()->flash('backup_codes', $this->twoFactor->newBackupCodes($this->user()));

        return $this->back('/account/security', __('New backup codes made. The old ones no longer work.'));
    }

    public function destroy(Request $request): Response
    {
        $this->confirmPassword($request, 'disable_password');
        $this->twoFactor->disable($this->user());
        ActivityLog::record($this->user()->getAuthIdentifier(), 'two_factor_off', $request);

        return $this->back('/account/security', __('Two-factor authentication is off.'));
    }
}
