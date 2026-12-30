<?php

declare(strict_types=1);

namespace Exora\Tests\Session;

use Exora\Core\Container\Container;
use Exora\Http\Request;
use Exora\Http\Response;
use Exora\Session\ArraySessionStore;
use Exora\Session\Csrf;
use Exora\Session\Middleware\StartSession;
use Exora\Session\Middleware\VerifyCsrfToken;
use Exora\Session\Session;
use Exora\Session\SessionConfig;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

/** Regression for JS-01 of the 1.11.0 audit: the client's CSRF cookie. */
final class CsrfCookieTest extends TestCase
{
    private ArraySessionStore $store;

    private SessionConfig $config;

    protected function setUp(): void
    {
        $this->store = new ArraySessionStore();
        $this->config = new SessionConfig(gcChance: 0);
    }

    public function testTheCookieTheClientReadsIsSentAndAccepted(): void
    {
        $page = $this->handle(Request::create('https://app.test/login'));
        $cookie = $this->cookie($page, 'XSRF-TOKEN');

        self::assertNotNull($cookie, 'no XSRF-TOKEN cookie, so the client has no token to send');
        self::assertStringNotContainsString('HttpOnly', $cookie, 'scripts cannot read it');
        self::assertStringContainsString('SameSite=Lax', $cookie);
        self::assertStringContainsString('Secure', $cookie);

        $token = explode('=', explode(';', $cookie)[0], 2)[1];
        $session = explode('=', explode(';', (string) $this->cookie($page, 'exora_session'))[0], 2)[1];
        $post = Request::create('https://app.test/login', 'POST', [], ['exora_session' => $session])
            ->withHeader('X-CSRF-TOKEN', $token);

        self::assertSame(200, $this->handle($post)->getStatusCode());
    }

    public function testTheCookieFollowsATokenThatChangesDuringTheRequest(): void
    {
        $token = '';
        $response = $this->handle(
            Request::create('http://app.test/'),
            function (Container $container) use (&$token): void {
                $csrf = $container->make(Csrf::class);
                \assert($csrf instanceof Csrf);
                $token = $csrf->regenerate();
            },
        );

        $cookie = (string) $this->cookie($response, 'XSRF-TOKEN');
        self::assertStringStartsWith('XSRF-TOKEN=' . $token . ';', $cookie);
        self::assertStringNotContainsString('Secure', $cookie);
    }

    private function handle(Request $request, ?\Closure $during = null): ResponseInterface
    {
        $container = new Container();
        $session = new Session($this->store, $this->config);
        $container->instance(SessionConfig::class, $this->config);
        $container->instance(Session::class, $session);
        $container->instance(Csrf::class, new Csrf($session));

        return (new StartSession($container))->handle(
            $request,
            fn (Request $started): ResponseInterface => (new VerifyCsrfToken($container))->handle(
                $started,
                function () use ($container, $during): ResponseInterface {
                    if ($during !== null) {
                        $during($container);
                    }

                    return new Response();
                },
            ),
        );
    }

    private function cookie(ResponseInterface $response, string $name): ?string
    {
        foreach ($response->getHeader('Set-Cookie') as $header) {
            if (str_starts_with($header, $name . '=')) {
                return $header;
            }
        }

        return null;
    }
}
