<?php

declare(strict_types=1);

namespace Exora\Tests\Auth;

use Exora\Auth\OAuth\OAuthException;
use Exora\Auth\OAuth\SocialLogin;
use Exora\Http\Client\Http;
use Exora\Session\ArraySessionStore;
use Exora\Session\Session;
use Exora\Session\SessionConfig;
use PHPUnit\Framework\TestCase;

class SocialLoginTest extends TestCase
{
    protected function tearDown(): void
    {
        Http::reset();
    }

    public function test_github_gives_only_the_verified_primary_email(): void
    {
        $social = $this->social();
        Http::fake([
            'https://github.com/login/oauth/access_token' => ['access_token' => 't'],
            'https://api.github.com/user' => ['id' => 42, 'login' => 'octo', 'name' => null, 'email' => 'public@example.test'],
            'https://api.github.com/user/emails' => [
                ['email' => 'old@example.test', 'primary' => false, 'verified' => true],
                ['email' => 'Real@Example.test', 'primary' => true, 'verified' => true],
            ],
        ]);

        parse_str((string) parse_url($social->begin('github'), PHP_URL_QUERY), $query);
        $who = $social->finish('github', ['code' => 'c', 'state' => $query['state']]);

        $this->assertSame(['42', 'real@example.test', 'octo'], [$who->id, $who->email, $who->name]);
    }

    public function test_a_state_is_used_once_and_only_for_its_service(): void
    {
        $social = $this->social();
        Http::fake(['*' => ['error' => 'bad_verification_code']]);

        foreach (['google', 'github'] as $service) {
            parse_str((string) parse_url($social->begin('github'), PHP_URL_QUERY), $query);

            try {
                $social->finish($service, ['code' => 'c', 'state' => $query['state']]);
                $this->fail('A sign-in without a token was accepted.');
            } catch (OAuthException $e) {
                $this->assertStringContainsString($service === 'github' ? 'bad_verification_code' : 'state', $e->getMessage());
            }
        }

        $this->assertSame(['github' => 'GitHub'], (new SocialLogin($this->session(), ['github' => ['client_id' => 'a', 'client_secret' => 'b'], 'google' => ['client_id' => 'a']], ''))->enabled());
    }

    private function social(): SocialLogin
    {
        $keys = ['client_id' => 'id', 'client_secret' => 'secret'];

        return new SocialLogin($this->session(), ['google' => $keys, 'github' => $keys], 'https://app.test/');
    }

    private function session(): Session
    {
        return new Session(new ArraySessionStore(), new SessionConfig());
    }
}
