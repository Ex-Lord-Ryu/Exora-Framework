<?php

namespace Tests\Feature;

use Exora\Auth\Totp;
use Exora\Auth\TwoFactor;
use Exora\Auth\User;
use Exora\Database\DB;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    public function test_an_account_with_two_factor_needs_a_code_to_log_in(): void
    {
        $this->get('/register');
        $this->post('/register', ['name' => 'Budi', 'email' => 'budi@example.com', 'password' => 'rahasia123', 'password_confirmation' => 'rahasia123']);

        $twoFactor = $this->app()->make(TwoFactor::class);
        $user = User::fromArray((array) DB::table('users')->first());
        $secret = $twoFactor->setUp($user);
        $step = intdiv(time(), Totp::PERIOD);
        $this->assertNotNull($twoFactor->confirm($user, Totp::code($secret, $step - 1)));

        $this->get('/dashboard');
        $this->post('/logout');
        $this->get('/login');
        $response = $this->post('/login', ['email' => 'budi@example.com', 'password' => 'rahasia123']);
        $this->assertSame('/two-factor', $response->getHeaderLine('Location'));
        $this->assertSame('/login', $this->get('/dashboard')->getHeaderLine('Location'));

        $this->get('/two-factor');
        $response = $this->post('/two-factor', ['code' => Totp::code($secret, $step)]);
        $this->assertSame('/dashboard', $response->getHeaderLine('Location'));
    }
}
