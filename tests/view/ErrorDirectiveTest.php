<?php

declare(strict_types=1);

namespace Exora\Tests\View;

use Exora\Core\Application;
use Exora\Http\Exception\Handler;
use Exora\Http\Exception\ValidationException;
use Exora\Http\Request;
use Exora\Session\Session;
use Exora\Session\SessionServiceProvider;
use Exora\View\ViewFactory;
use Exora\View\ViewServiceProvider;
use PHPUnit\Framework\TestCase;

class ErrorDirectiveTest extends TestCase
{
    protected string $base;

    protected Application $app;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/exora-err-' . uniqid();
        mkdir($this->base, 0775, true);
        file_put_contents($this->base . '/form.exo.php', "@error('email')<b>{{ \$message }}</b>@enderror|{{ \$errors->any() ? 'yes' : 'no' }}|mail@example.com");
        $this->app = new Application($this->base);
        $this->app->instance('config', new \Exora\Core\Config\Repository([
            'session' => ['driver' => 'array'],
            'view' => ['path' => $this->base, 'compiled' => $this->base . '/compiled'],
        ]));
        $this->app->registerProviders(SessionServiceProvider::class, ViewServiceProvider::class);
    }

    protected function tearDown(): void
    {
        Application::setInstance(null);
        array_map('unlink', glob($this->base . '/compiled/*') ?: []);
        @rmdir($this->base . '/compiled');
        array_map('unlink', glob($this->base . '/*.php') ?: []);
        @rmdir($this->base);
    }

    public function test_errors_are_empty_without_a_session(): void
    {
        $this->assertSame('|no|mail@example.com', $this->renderForm());
        $session = $this->app->make(Session::class);
        $this->assertInstanceOf(Session::class, $session);
        $this->assertFalse($session->isStarted(), 'Rendering must not start a session.');
    }

    public function test_flashed_errors_show_and_passwords_are_not_kept(): void
    {
        $session = $this->app->make(Session::class);
        $this->assertInstanceOf(Session::class, $session);
        $session->startNew();
        $request = Request::create('/register', 'POST', [
            'email' => 'x', 'password' => 'hunter2', 'password_confirmation' => 'hunter2',
            'current_password' => 'old', '_token' => 't',
        ]);

        (new Handler())->render($request, new ValidationException('Invalid.', ['email' => ['Email <salah>.']]));

        $this->assertSame(['email' => 'x'], $session->getOldInput());
        $this->assertSame('<b>Email &lt;salah&gt;.</b>|yes|mail@example.com', $this->renderForm());
    }

    protected function renderForm(): string
    {
        $factory = $this->app->make(ViewFactory::class);
        $this->assertInstanceOf(ViewFactory::class, $factory);

        return trim($factory->make('form')->render());
    }
}
