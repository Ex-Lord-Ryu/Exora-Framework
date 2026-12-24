<?php

namespace Tests\Feature;

use Exora\Auth\EmailVerification;
use Exora\Database\DB;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    protected function setUp(): void
    {
        $_ENV['AUTH_VERIFY_EMAIL'] = 'true';
        parent::setUp();
    }

    protected function tearDown(): void
    {
        unset($_ENV['AUTH_VERIFY_EMAIL']);
        parent::tearDown();
    }

    public function test_the_dashboard_waits_until_the_address_is_confirmed(): void
    {
        $this->register();
        $this->assertSame('/email/verify', $this->get('/dashboard')->getHeaderLine('Location'));
        $this->assertStringContainsString('budi@example.com', (string) $this->get('/email/verify')->getBody());

        $this->assertSame('/email/verify', $this->get('/email/verify/wrong')->getHeaderLine('Location'));

        $token = $this->app()->make(EmailVerification::class)->issue('budi@example.com');
        $this->assertSame('/dashboard', $this->get('/email/verify/' . $token)->getHeaderLine('Location'));
        $this->assertSame(200, $this->get('/dashboard')->getStatusCode());
        $this->assertNotNull(DB::table('users')->first()['email_verified_at']);
    }

    public function test_a_link_for_another_address_does_not_count(): void
    {
        $this->register();
        $token = $this->app()->make(EmailVerification::class)->issue('other@example.com');

        $this->get('/email/verify/' . $token);
        $this->assertNull(DB::table('users')->first()['email_verified_at']);
    }

    private function register(): void
    {
        $this->get('/register');
        $this->post('/register', [
            'name' => 'Budi',
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ]);
    }
}
