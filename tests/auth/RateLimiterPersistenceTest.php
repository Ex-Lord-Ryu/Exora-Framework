<?php

declare(strict_types=1);

namespace Exora\Tests\Auth;

use Exora\Auth\AuthServiceProvider;
use Exora\Auth\RateLimiter;
use Exora\Core\Application;
use PHPUnit\Framework\TestCase;

class RateLimiterPersistenceTest extends TestCase
{
    protected string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/exora-rate-' . uniqid();
        mkdir($this->base, 0775, true);
    }

    protected function tearDown(): void
    {
        Application::setInstance(null);
        $dir = $this->base . '/storage/rate-limits';
        array_map('unlink', glob($dir . '/*') ?: []);
        @rmdir($dir);
        @rmdir($this->base . '/storage');
        @rmdir($this->base);
    }

    public function test_attempts_survive_a_new_request(): void
    {
        $this->limiter()->hit('login:a', 60);
        $this->limiter()->hit('login:a', 60);

        $next = $this->limiter();
        $this->assertSame(2, $next->attempts('login:a'));
        $this->assertTrue($next->tooManyAttempts('login:a', 2));
        $this->assertFalse($next->tooManyAttempts('login:b', 2));

        $next->clear('login:a');
        $this->assertSame(0, $this->limiter()->attempts('login:a'));
    }

    protected function limiter(): RateLimiter
    {
        $app = new Application($this->base);
        $app->registerProviders(AuthServiceProvider::class);
        $limiter = $app->make(RateLimiter::class);
        $this->assertInstanceOf(RateLimiter::class, $limiter);

        return $limiter;
    }
}
