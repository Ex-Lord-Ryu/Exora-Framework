<?php

declare(strict_types=1);

namespace Exora\Tests\Auth;

use Exora\Auth\Middleware\Authenticate;
use Exora\Auth\Middleware\RedirectIfAuthenticated;
use Exora\Core\Application;
use Exora\Core\DefaultProviders;
use Exora\Core\Env\Dotenv;
use Exora\Database\DatabaseManager;
use Exora\Database\Migrations\Migrator;
use Exora\Http\HttpKernel;
use Exora\Http\Request;
use Exora\Http\Router\Router;
use Exora\Session\Middleware\StartSession;
use Exora\Session\Middleware\VerifyCsrfToken;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

/**
 * The account pages shipped with the skeleton, on a copy of it. Every request
 * boots a new application, as under PHP-FPM.
 */
class SkeletonAuthTest extends TestCase
{
    private static ?\Closure $autoloader = null;

    private string $base;

    /** @var array<string, string> the browser's cookie jar */
    private array $cookies = [];

    public static function setUpBeforeClass(): void
    {
        self::$autoloader = static function (string $class): void {
            if (str_starts_with($class, 'App\\')) {
                $file = dirname(__DIR__, 2) . '/skeleton/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';

                if (is_file($file)) {
                    require $file;
                }
            }
        };
        spl_autoload_register(self::$autoloader);
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$autoloader !== null) {
            spl_autoload_unregister(self::$autoloader);
        }
    }

    protected function setUp(): void
    {
        $skeleton = dirname(__DIR__, 2) . '/skeleton';
        $this->base = sys_get_temp_dir() . '/exora-accounts-' . uniqid();

        foreach (['config', 'resources', 'routes', 'database', 'lang'] as $directory) {
            $this->copy($skeleton . '/' . $directory, $this->base . '/' . $directory);
        }

        mkdir($this->base . '/storage', 0775, true);
        file_put_contents($this->base . '/.env', "APP_ENV=testing\nAPP_NAME=Toko\nAPP_LOCALE=id\nAPP_URL=https://toko.test\nDB_CONNECTION=sqlite\nMAIL_DRIVER=log\n");
        Dotenv::clear();
        $db = $this->boot()->make(DatabaseManager::class);
        $this->assertInstanceOf(DatabaseManager::class, $db);
        touch($this->base . '/storage/database.sqlite');
        (new Migrator($db->connection(), $this->base . '/database/migrations'))->run();
    }

    protected function tearDown(): void
    {
        Application::setInstance(null);
        \Exora\Database\Schema::setManager(null);
        \Exora\Database\DB::setManager(null);
        \Exora\Database\Orm\Model::setConnectionResolver(null);
        Dotenv::clear();
        gc_collect_cycles();
        $this->delete($this->base);
    }

    public function test_guests_are_sent_to_login_and_every_form_renders(): void
    {
        $response = $this->send('GET', '/dashboard');
        $this->assertRedirect('/login', $response);

        foreach (['/login' => 'Masuk', '/register' => 'Buat akun', '/forgot-password' => 'Lupa password', '/reset-password/abc?email=a@b.test' => 'Password baru'] as $uri => $text) {
            $response = $this->send('GET', $uri);
            $this->assertSame(200, $response->getStatusCode(), $uri);
            $this->assertStringContainsString($text, (string) $response->getBody(), $uri);
            $this->assertStringContainsString('name="_token"', (string) $response->getBody(), $uri);
        }
    }

    public function test_register_logs_in_and_logout_ends_it(): void
    {
        $this->assertRedirect('/dashboard', $this->register());
        $this->assertStringContainsString('Budi', (string) $this->send('GET', '/dashboard')->getBody());
        $this->assertRedirect('/dashboard', $this->send('GET', '/login'));

        $row = $this->connection()->table('users')->first();
        $this->assertSame('budi@toko.test', $row['email'] ?? null);
        $this->assertNotSame('rahasia123', $row['password'] ?? null);

        $this->assertRedirect('/', $this->post('/logout'));
        $this->assertRedirect('/login', $this->send('GET', '/dashboard'));
    }

    public function test_register_refuses_bad_input_and_keeps_no_password(): void
    {
        $this->register();
        $this->post('/logout');

        $this->send('GET', '/register');
        $response = $this->post('/register', ['name' => 'Lain', 'email' => 'BUDI@toko.test', 'password' => 'pendek', 'password_confirmation' => 'beda'], '/register');
        $this->assertRedirect('/register', $response);
        $html = (string) $this->send('GET', '/register')->getBody();
        $this->assertStringContainsString('email sudah digunakan', $html);
        $this->assertStringContainsString('value="Lain"', $html);
        $this->assertStringNotContainsString('pendek', $html);
        $this->assertSame(1, $this->connection()->table('users')->count());
    }

    public function test_login_checks_the_password_and_is_rate_limited(): void
    {
        $this->register();
        $this->post('/logout');

        $this->send('GET', '/login');

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'budi@toko.test', 'password' => 'salah-sekali'], '/login');
        }

        $this->assertStringContainsString('Email atau password salah', (string) $this->send('GET', '/login')->getBody());

        // The sixth try is refused even with the right password.
        $this->post('/login', ['email' => 'budi@toko.test', 'password' => 'rahasia123'], '/login');
        $this->assertStringContainsString('Terlalu banyak percobaan', (string) $this->send('GET', '/login')->getBody());
        $this->assertRedirect('/login', $this->send('GET', '/dashboard'));
    }

    public function test_remember_me_and_posts_without_a_csrf_token(): void
    {
        $this->register();
        $this->post('/logout');
        $this->send('GET', '/login');

        $this->assertSame(419, $this->send('POST', '/login', ['email' => 'budi@toko.test', 'password' => 'rahasia123'])->getStatusCode());

        $this->assertRedirect('/dashboard', $this->post('/login', ['email' => ' Budi@Toko.test ', 'password' => 'rahasia123', 'remember' => '1']));
        $this->assertArrayHasKey('exora_remember', $this->cookies);

        unset($this->cookies['exora_session']);
        $this->assertSame(200, $this->send('GET', '/dashboard')->getStatusCode());
    }

    public function test_password_reset_uses_a_single_use_link_and_ends_other_sessions(): void
    {
        $this->register();
        $other = $this->cookies;
        $this->cookies = [];

        $this->send('GET', '/forgot-password');
        $this->assertRedirect('/forgot-password', $this->post('/forgot-password', ['email' => 'budi@toko.test'], '/forgot-password'));
        $known = (string) $this->send('GET', '/forgot-password')->getBody();
        $this->assertStringContainsString('Jika email itu terdaftar', $known);

        // An unknown address gets the same answer and no mail.
        $this->post('/forgot-password', ['email' => 'siapa@toko.test'], '/forgot-password');
        $this->assertStringContainsString('Jika email itu terdaftar', (string) $this->send('GET', '/forgot-password')->getBody());
        $this->assertSame(1, $this->connection()->table('password_reset_tokens')->count());

        $log = (string) file_get_contents((glob($this->base . '/storage/logs/*.log') ?: [''])[0]);
        $this->assertStringNotContainsString('siapa@toko.test', $log);
        $this->assertSame(1, preg_match('#https://toko\.test/reset-password/([a-f0-9]{64})\?email=budi%40toko\.test#', $log, $match));
        $token = $match[1] ?? '';
        $this->assertNotSame($token, $this->connection()->table('password_reset_tokens')->first()['token_hash'] ?? null);

        $input = ['token' => $token, 'email' => 'budi@toko.test', 'password' => 'baru-sekali-9', 'password_confirmation' => 'baru-sekali-9'];
        $this->send('GET', '/reset-password/' . $token . '?email=budi@toko.test');
        $this->assertRedirect('/login', $this->post('/reset-password', $input));

        // Used once: the same link no longer works.
        $this->post('/reset-password', ['password' => 'lagi-lagi-10', 'password_confirmation' => 'lagi-lagi-10'] + $input, '/login');
        $this->assertStringContainsString('tidak berlaku', (string) $this->send('GET', '/login')->getBody());

        $this->assertRedirect('/dashboard', $this->post('/login', ['email' => 'budi@toko.test', 'password' => 'baru-sekali-9']));

        $this->cookies = $other;
        $this->assertRedirect('/login', $this->send('GET', '/dashboard'));
    }

    public function test_an_expired_reset_link_is_refused(): void
    {
        $this->register();
        $this->post('/logout');
        $this->send('GET', '/forgot-password');
        $this->post('/forgot-password', ['email' => 'budi@toko.test']);
        $log = (string) file_get_contents((glob($this->base . '/storage/logs/*.log') ?: [''])[0]);
        preg_match('#reset-password/([a-f0-9]{64})#', $log, $match);
        $this->connection()->table('password_reset_tokens')->update(['expires_at' => time() - 1]);

        $this->post('/reset-password', ['token' => $match[1] ?? '', 'email' => 'budi@toko.test', 'password' => 'baru-sekali-9', 'password_confirmation' => 'baru-sekali-9'], '/login');
        $this->assertStringContainsString('tidak berlaku', (string) $this->send('GET', '/login')->getBody());
        $this->post('/login', ['email' => 'budi@toko.test', 'password' => 'baru-sekali-9']);
        $this->assertRedirect('/login', $this->send('GET', '/dashboard'));
    }

    private function register(): ResponseInterface
    {
        $this->send('GET', '/register');

        return $this->post('/register', ['name' => 'Budi', 'email' => 'budi@toko.test', 'password' => 'rahasia123', 'password_confirmation' => 'rahasia123']);
    }

    /**
     * A form post with the CSRF token of the last page seen.
     *
     * @param array<string, string> $data
     */
    private function post(string $uri, array $data = [], string $referer = '/'): ResponseInterface
    {
        return $this->send('POST', $uri, $data + ['_token' => $this->token], $referer);
    }

    private string $token = '';

    /**
     * @param array<string, string> $data
     */
    private function send(string $method, string $uri, array $data = [], string $referer = '/'): ResponseInterface
    {
        $app = $this->boot();
        $router = new Router();
        $app->instance(Router::class, $router);
        $base = $this->base;
        $router->group(['middleware' => ['web']], function () use ($router, $base): void {
            require $base . '/routes/web.php';
        });
        $kernel = new HttpKernel($app, $router);
        $kernel->middlewareGroup('web', [StartSession::class, VerifyCsrfToken::class]);
        $kernel->aliasMiddleware(['auth' => Authenticate::class, 'guest' => RedirectIfAuthenticated::class]);

        $response = $kernel->handle(Request::create($uri, $method, $data, $this->cookies, [], ['HTTP_REFERER' => $referer]));

        foreach ($response->getHeader('Set-Cookie') as $header) {
            [$pair] = explode(';', $header);
            [$name, $value] = explode('=', $pair, 2);

            if ($value === '') {
                unset($this->cookies[$name]);
            } else {
                $this->cookies[$name] = $value;
            }
        }

        if (preg_match('/name="_token" value="([^"]+)"/', (string) $response->getBody(), $match) === 1) {
            $this->token = $match[1];
        }

        return $response;
    }

    private function boot(): Application
    {
        $app = new Application($this->base);
        $app->registerProviders(DefaultProviders::all());
        $app->bootstrap();

        return $app;
    }

    private function connection(): \Exora\Database\Connection
    {
        $db = $this->boot()->make(DatabaseManager::class);
        $this->assertInstanceOf(DatabaseManager::class, $db);

        return $db->connection();
    }

    private function assertRedirect(string $location, ResponseInterface $response): void
    {
        $this->assertSame(302, $response->getStatusCode(), (string) $response->getBody());
        $this->assertSame($location, $response->getHeaderLine('Location'));
    }

    private function copy(string $from, string $to): void
    {
        mkdir($to, 0775, true);

        foreach (scandir($from) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            is_dir("$from/$item") ? $this->copy("$from/$item", "$to/$item") : copy("$from/$item", "$to/$item");
        }
    }

    private function delete(string $path): void
    {
        foreach (scandir($path) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            is_dir("$path/$item") ? $this->delete("$path/$item") : unlink("$path/$item");
        }

        rmdir($path);
    }
}
