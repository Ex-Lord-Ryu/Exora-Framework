<?php

declare(strict_types=1);

namespace Exora\Tests\Auth;

use Exora\Auth\Middleware\Authenticate;
use Exora\Auth\Middleware\EnsureEmailIsVerified;
use Exora\Auth\Middleware\RedirectIfAuthenticated;
use Exora\Auth\Totp;
use Exora\Core\Application;
use Exora\Core\DefaultProviders;
use Exora\Core\Env\Dotenv;
use Exora\Database\DatabaseManager;
use Exora\Database\Migrations\Migrator;
use Exora\Http\HttpKernel;
use Exora\Http\Message\UploadedFile;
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
        file_put_contents($this->base . '/.env', "APP_ENV=testing\nAPP_NAME=Toko\nAPP_LOCALE=id\nAPP_URL=https://toko.test\nMAIL_DRIVER=log\nRESET_RESPONSE_SECONDS=0\n" . $this->databaseEnv());
        Dotenv::clear();
        $db = $this->boot()->make(DatabaseManager::class);
        $this->assertInstanceOf(DatabaseManager::class, $db);
        touch($this->base . '/storage/database.sqlite');
        $this->dropTables();
        (new Migrator($db->connection(), $this->base . '/database/migrations'))->run();
    }

    /**
     * The .env lines that choose the database; MySQL and PostgreSQL override this.
     */
    protected function databaseEnv(): string
    {
        return "DB_CONNECTION=sqlite\n";
    }

    /**
     * A server database outlives the test, unlike the SQLite file.
     */
    private function dropTables(): void
    {
        foreach (['activities', 'social_accounts', 'api_tokens', 'users', 'remember_tokens', 'password_reset_tokens', 'email_verification_tokens', 'two_factor_secrets', 'jobs', 'failed_jobs', 'role_permissions', 'migrations'] as $table) {
            $this->connection()->statement('drop table if exists ' . $table);
        }
    }

    protected function tearDown(): void
    {
        if (is_file($this->base . '/.env')) {
            $this->dropTables();
        }

        \Exora\Http\Client\Http::reset();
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

    public function test_admin_pages_are_for_administrators_only(): void
    {
        $this->assertRedirect('/login', $this->send('GET', '/admin/users'));
        $this->register();
        $this->assertSame(403, $this->send('GET', '/admin/users')->getStatusCode());
        $this->assertStringNotContainsString('/admin/users', (string) $this->send('GET', '/dashboard')->getBody());

        $users = fn () => $this->connection()->table('users');
        $users()->where('email', '=', 'budi@toko.test')->update(['role' => 'admin']);
        $users()->insert(['name' => 'Sari_100%', 'email' => 'sari@toko.test', 'password' => 'x', 'role' => 'user']);
        $sari = $users()->where('email', '=', 'sari@toko.test')->first()['id'] ?? 0;
        $budi = $users()->where('email', '=', 'budi@toko.test')->first()['id'] ?? 0;

        $this->assertStringContainsString('/admin/users', (string) $this->send('GET', '/dashboard')->getBody());
        $found = (string) $this->send('GET', '/admin/users?q=SARI')->getBody();
        $this->assertStringContainsString('sari@toko.test', $found);
        $this->assertStringNotContainsString('>budi@toko.test</td>', $found);
        // "%" and "_" are searched for, not used as wildcards.
        $this->assertStringContainsString('sari@toko.test', (string) $this->send('GET', '/admin/users?q=' . urlencode('_100%'))->getBody());
        $this->assertStringNotContainsString('>budi@toko.test</td>', (string) $this->send('GET', '/admin/users?q=' . urlencode('%'))->getBody());

        $this->assertRedirect('/admin/users', $this->post("/admin/users/{$sari}/role", ['role' => 'admin']));
        $this->assertSame('admin', $users()->where('id', '=', $sari)->first()['role'] ?? null);

        // A role with stored permissions can be chosen; a made-up one cannot.
        $this->connection()->table('role_permissions')->insert(['role' => 'cashier', 'permission' => 'sales.view']);
        $this->assertStringContainsString('<option value="cashier"', (string) $this->send('GET', '/admin/users')->getBody());
        $this->post("/admin/users/{$sari}/role", ['role' => 'cashier']);
        $this->assertSame('cashier', $users()->where('id', '=', $sari)->first()['role'] ?? null);
        $this->post("/admin/users/{$sari}/role", ['role' => 'owner']);
        $this->assertSame('user', $users()->where('id', '=', $sari)->first()['role'] ?? null);

        // Never yourself, so an administrator always remains.
        $this->assertSame(403, $this->post("/admin/users/{$budi}/role", ['role' => 'user'])->getStatusCode());
        $this->assertSame(403, $this->post("/admin/users/{$budi}/delete")->getStatusCode());
        $this->assertSame(404, $this->post('/admin/users/999999/delete')->getStatusCode());

        $this->assertRedirect('/admin/users', $this->post("/admin/users/{$sari}/delete"));
        $this->assertNull($users()->where('id', '=', $sari)->first());
        $this->assertNotNull($users()->where('id', '=', $budi)->first());
    }

    public function test_social_sign_in_is_offered_only_when_set_up(): void
    {
        $this->assertStringNotContainsString('/auth/google', (string) $this->send('GET', '/login')->getBody());
        $this->assertSame(404, $this->send('GET', '/auth/google')->getStatusCode());
    }

    public function test_google_sign_in_creates_an_account_once(): void
    {
        $this->useGoogle();
        $this->assertStringContainsString('href="/auth/google"', (string) $this->send('GET', '/login')->getBody());

        $this->assertRedirect('/dashboard', $this->google(['sub' => 'g-1', 'email' => 'Ani@Toko.test', 'email_verified' => true, 'name' => 'Ani']));
        $user = $this->connection()->table('users')->first();
        $this->assertSame('ani@toko.test', $user['email'] ?? null);
        $this->assertNotNull($user['email_verified_at'] ?? null);

        // The same Google account again, even after its address changed.
        $this->post('/logout');
        $this->assertRedirect('/dashboard', $this->google(['sub' => 'g-1', 'email' => 'new@toko.test', 'email_verified' => true]));
        $this->assertSame(1, $this->connection()->table('users')->count());
    }

    public function test_an_email_alone_never_opens_an_existing_account(): void
    {
        $this->useGoogle();
        $this->register();
        $this->post('/logout');
        $claim = ['sub' => 'g-2', 'email' => 'budi@toko.test', 'email_verified' => true, 'name' => 'Budi'];

        // Not verified here: whoever registered it may not own the address.
        $this->assertRedirect('/login', $this->google($claim));
        $this->assertRedirect('/login', $this->send('GET', '/dashboard'));
        $this->assertSame(0, $this->connection()->table('social_accounts')->count());

        // Not verified at Google: not used at all.
        $this->assertRedirect('/login', $this->google(['sub' => 'g-3', 'email' => 'x@toko.test', 'email_verified' => false]));
        $this->assertSame(1, $this->connection()->table('users')->count());

        $this->connection()->table('users')->where('email', '=', 'budi@toko.test')->update(['email_verified_at' => date('Y-m-d H:i:s')]);
        $this->assertRedirect('/dashboard', $this->google($claim));
        $this->assertSame(1, $this->connection()->table('users')->count());
        $this->assertSame(1, $this->connection()->table('social_accounts')->count());
    }

    public function test_a_callback_needs_the_state_of_this_visitor(): void
    {
        $this->useGoogle();
        $fake = \Exora\Http\Client\Http::fake();

        $this->send('GET', '/auth/google');
        $this->assertRedirect('/login', $this->send('GET', '/auth/google/callback?code=abc&state=someone-elses'));
        $this->assertRedirect('/login', $this->send('GET', '/auth/google/callback?code=abc'));
        $this->assertSame([], $fake->sent());
    }

    public function test_google_is_connected_and_disconnected_from_the_security_page(): void
    {
        $this->useGoogle();
        $this->register();

        $this->post('/account/social/google', ['connect_password' => 'wrong']);
        $this->assertSame(0, $this->connection()->table('social_accounts')->count());

        $response = $this->post('/account/social/google', ['connect_password' => 'rahasia123']);
        $this->assertStringStartsWith('https://accounts.google.com/', $response->getHeaderLine('Location'));
        $this->assertRedirect('/account/security', $this->answerGoogle($response->getHeaderLine('Location'), ['sub' => 'g-9', 'email' => 'other@toko.test', 'email_verified' => true]));
        $this->assertSame(1, $this->connection()->table('social_accounts')->count());

        $this->post('/logout');
        $this->assertRedirect('/dashboard', $this->google(['sub' => 'g-9']));

        $this->assertStringContainsString('/account/social/google/disconnect', (string) $this->send('GET', '/account/security')->getBody());
        // Without the password the account stays connected.
        $this->post('/account/social/google/disconnect');
        $this->assertSame(1, $this->connection()->table('social_accounts')->count());
        $this->assertRedirect('/account/security', $this->post('/account/social/google/disconnect', ['disconnect_password' => 'rahasia123']));
        $this->assertSame(0, $this->connection()->table('social_accounts')->count());
    }

    private function useGoogle(): void
    {
        file_put_contents($this->base . '/.env', "GOOGLE_CLIENT_ID=test-id\nGOOGLE_CLIENT_SECRET=test-secret\n", FILE_APPEND);
        Dotenv::clear();
    }

    /**
     * @param array<string, mixed> $who what Google says about the visitor
     */
    private function google(array $who): ResponseInterface
    {
        $response = $this->send('GET', '/auth/google');

        return $this->answerGoogle($response->getHeaderLine('Location'), $who);
    }

    /**
     * @param array<string, mixed> $who
     */
    private function answerGoogle(string $location, array $who): ResponseInterface
    {
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('https://toko.test/auth/google/callback', $query['redirect_uri'] ?? null);
        $this->assertSame('S256', $query['code_challenge_method'] ?? null);

        \Exora\Http\Client\Http::fake([
            'https://oauth2.googleapis.com/token' => ['access_token' => 'token'],
            'https://openidconnect.googleapis.com/v1/userinfo' => $who,
        ]);
        $state = is_string($query['state'] ?? null) ? $query['state'] : '';

        return $this->send('GET', '/auth/google/callback?code=abc&state=' . $state);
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

    public function test_guesses_from_many_addresses_stop_at_the_account_limit(): void
    {
        $this->register();
        $this->post('/logout');

        for ($i = 1; $i <= 21; $i++) {
            $this->address = "198.51.100.{$i}";
            $this->post('/login', ['email' => 'budi@toko.test', 'password' => 'salah-' . $i], '/login');
        }

        $this->address = '203.0.113.77';
        $this->post('/login', ['email' => 'budi@toko.test', 'password' => 'rahasia123'], '/login');

        $this->assertSame(302, $this->send('GET', '/dashboard')->getStatusCode(), 'still a guest');
    }

    public function test_a_token_does_only_what_it_was_given(): void
    {
        $this->register();
        $this->post('/logout');
        $id = $this->connection()->table('users')->first()['id'] ?? 0;
        $tokens = new \Exora\Auth\ApiTokens($this->connection());
        $reader = $tokens->issue($id, 'reader', ['cars:read']);
        $expired = $tokens->issue($id, 'old', ['*'], 1);
        $this->connection()->table('api_tokens')->where('name', '=', 'old')->update(['expires_at' => '2000-01-01 00:00:00']);

        $this->assertSame(['cars:read'], $tokens->find($reader)['abilities'] ?? null);
        $this->assertNull($tokens->find($expired));
        $this->assertNull($tokens->find('nothing'));

        $guard = new \Exora\Auth\TokenGuard(new \Exora\Auth\DatabaseUserProvider($this->connection(), 'users'), null, $tokens);
        $guard->setRequest(\Exora\Http\Request::create('/', 'GET', [], [], [], ['HTTP_AUTHORIZATION' => "Bearer {$reader}"]));
        $this->assertTrue($guard->tokenCan('cars:read'));
        $this->assertFalse($guard->tokenCan('cars:write'));

        $users = new \Exora\Auth\DatabaseUserProvider($this->connection(), 'users');
        $user = $users->retrieveById($id);
        $this->assertNotNull($user);
        $users->updatePassword($user, 'sandi-baru-9021');
        $this->assertNull($tokens->find($reader));
    }

    public function test_a_confirmed_password_opens_the_guarded_page_for_a_while(): void
    {
        $this->register();
        file_put_contents($this->base . '/routes/web.php', "\n\\Exora\\Http\\Route::get('/vault', fn () => 'open')->middleware(['auth', 'confirm']);\n", FILE_APPEND);

        $this->assertRedirect('/confirm-password', $this->send('GET', '/vault'));
        $this->assertStringContainsString('name="password"', (string) $this->send('GET', '/confirm-password')->getBody());
        $this->post('/confirm-password', ['password' => 'salah-sekali'], '/confirm-password');
        $this->assertRedirect('/confirm-password', $this->send('GET', '/vault'));
        $this->assertRedirect('/vault', $this->post('/confirm-password', ['password' => 'rahasia123'], '/confirm-password'));
        $this->assertSame(200, $this->send('GET', '/vault')->getStatusCode());
    }

    public function test_weak_passwords_and_outside_referrers_are_refused(): void
    {
        $this->send('GET', '/register');
        $response = $this->post('/register', ['name' => 'Ani', 'email' => 'ani@toko.test', 'password' => 'password', 'password_confirmation' => 'password'], 'https://evil.example/login');

        $this->assertRedirect('/', $response);
        $this->assertSame(0, $this->connection()->table('users')->count());
    }

    public function test_a_new_password_ends_the_api_token(): void
    {
        $this->register();
        $users = new \Exora\Auth\DatabaseUserProvider($this->connection(), 'users');
        $user = $users->retrieveByCredentials(['email' => 'budi@toko.test']);
        $this->assertNotNull($user);
        $token = $users->createToken($user);

        $users->updatePassword($user, 'sandi-baru-9021');

        $this->assertNull($users->retrieveByToken($token));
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

    public function test_the_dashboard_has_its_own_menu(): void
    {
        $this->register();
        $dashboard = (string) $this->send('GET', '/dashboard')->getBody();
        $this->assertStringContainsString('href="/account/security"', $dashboard);
        $this->assertStringNotContainsString('href="/about"', $dashboard);

        $home = (string) $this->send('GET', '/')->getBody();
        $this->assertStringContainsString('Buka dasbor', $home);
        $this->assertStringNotContainsString('href="/profile"', $home);
    }

    public function test_the_dashboard_lists_the_latest_account_activity(): void
    {
        $this->register();
        $this->send('GET', '/account/security');
        $this->post('/account/logout-others', ['logout_password' => 'rahasia123']);
        $html = (string) $this->send('GET', '/dashboard')->getBody();

        $this->assertLessThan(strpos($html, 'Akun dibuat'), (int) strpos($html, 'Perangkat lain dikeluarkan'), 'newest first');
        $this->assertStringContainsString('127.0.0.1', $html);

        for ($i = 0; $i < 60; $i++) {
            $this->connection()->table('activities')->insert(['user_id' => $this->userRow()['id'], 'action' => 'login', 'device' => '-', 'ip' => '-']);
        }

        $this->post('/logout');
        $this->send('GET', '/login');
        $this->post('/login', ['email' => 'budi@toko.test', 'password' => 'rahasia123']);
        $this->assertSame(50, $this->connection()->table('activities')->count());

        $this->send('GET', '/account/security');
        $this->post('/account/delete', ['delete_password' => 'rahasia123']);
        $this->assertSame(0, $this->connection()->table('activities')->count());
    }

    public function test_forgot_password_takes_as_long_for_unknown_addresses(): void
    {
        $this->register();
        $this->post('/logout');
        file_put_contents($this->base . '/.env', "RESET_RESPONSE_SECONDS=0.4\n", FILE_APPEND);
        Dotenv::clear();
        $this->send('GET', '/forgot-password');

        foreach (['budi@toko.test', 'tidak-ada@toko.test'] as $email) {
            $started = microtime(true);
            $this->post('/forgot-password', ['email' => $email]);
            // The pause can end a few milliseconds early on Windows.
            $this->assertGreaterThanOrEqual(0.39, microtime(true) - $started, $email);
        }
    }

    public function test_a_visitor_can_switch_language(): void
    {
        $this->assertStringContainsString('href="/locale/en"', (string) $this->send('GET', '/login')->getBody());

        $this->assertRedirect('/login', $this->send('GET', '/locale/en', [], 'https://toko.test/login'));
        $this->assertSame('en', $this->cookies['exora_locale']);
        $html = (string) $this->send('GET', '/login')->getBody();
        $this->assertStringContainsString('<html lang="en">', $html);
        $this->assertStringContainsString('Forgot your password?', $html);
        $this->assertStringContainsString('Page not found', (string) $this->send('GET', '/nothing-here')->getBody());

        $this->post('/login', ['email' => '', 'password' => '']);
        $this->assertStringContainsString('field is required', (string) $this->send('GET', '/login')->getBody());

        // Another site as Referer only ever leads to a path on this one.
        $this->assertRedirect('/phish', $this->send('GET', '/locale/id', [], 'https://evil.test/phish'));
        $this->assertStringContainsString('Lupa password?', (string) $this->send('GET', '/login')->getBody());

        $this->send('GET', '/locale/xx');
        $this->assertSame('id', $this->cookies['exora_locale'], 'unknown languages are ignored');
    }

    public function test_account_pages_need_a_login(): void
    {
        foreach (['/profile', '/profile/photo', '/account/security'] as $uri) {
            $this->assertRedirect('/login', $this->send('GET', $uri));
        }
    }

    public function test_profile_changes_need_the_password_only_for_the_email(): void
    {
        $this->register();
        $this->send('GET', '/profile');

        $this->assertRedirect('/profile', $this->post('/profile', ['name' => 'Budi Baru', 'email' => 'budi@toko.test'], '/profile'));
        $this->assertStringContainsString('Profil disimpan', (string) $this->send('GET', '/profile')->getBody());

        $this->post('/profile', ['name' => 'Budi Baru', 'email' => 'lain@toko.test', 'profile_password' => 'salah-sekali'], '/profile');
        $html = (string) $this->send('GET', '/profile')->getBody();
        $this->assertStringContainsString('Password salah', $html);
        $this->assertStringNotContainsString('salah-sekali', $html);
        $this->assertStringNotContainsString('salah-sekali', $this->sessionFiles());
        $this->assertSame('budi@toko.test', $this->userRow()['email'] ?? null);

        $this->post('/profile', ['name' => 'Budi Baru', 'email' => 'lain@toko.test', 'profile_password' => 'rahasia123'], '/profile');
        $this->assertSame(['lain@toko.test', 'Budi Baru'], [$this->userRow()['email'] ?? null, $this->userRow()['name'] ?? null]);
    }

    public function test_the_photo_is_checked_stored_privately_and_replaced(): void
    {
        $this->register();
        $this->send('GET', '/profile');
        $form = ['name' => 'Budi', 'email' => 'budi@toko.test'];
        $png = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        // Text with an image name, and an image that is too large.
        $this->post('/profile', $form, '/profile', ['avatar' => $this->upload('foto.png', 'bukan gambar')]);
        $this->assertStringContainsString('JPG, PNG, atau WebP', (string) $this->send('GET', '/profile')->getBody());
        $this->post('/profile', $form, '/profile', ['avatar' => $this->upload('foto.png', $png . str_repeat('0', 10 * 1024 * 1024))]);
        // 10 MB with gd, but never more than php.ini allows: often only 2 MB.
        $limit = min(extension_loaded('gd') ? 10 * 1024 * 1024 : 2 * 1024 * 1024, ini_parse_quantity((string) ini_get('upload_max_filesize')) ?: PHP_INT_MAX);
        $this->assertStringContainsString('paling besar ' . intdiv($limit, 1024 * 1024) . ' MB', (string) $this->send('GET', '/profile')->getBody());
        $this->assertNull($this->userRow()['avatar'] ?? null);

        $this->post('/profile', $form, '/profile', ['avatar' => $this->upload('../../nakal.png', $png)]);
        $first = (string) ($this->userRow()['avatar'] ?? '');
        $this->assertMatchesRegularExpression('#^avatars/[a-f0-9]{40}\.jpg$#', $first);
        $this->assertFileExists($this->base . '/storage/app/private/' . $first);

        $photo = $this->send('GET', '/profile/photo');
        $this->assertSame('image/jpeg', $photo->getHeaderLine('Content-Type'));

        // A large photo is stored small and square.
        $large = imagecreatetruecolor(1200, 900);
        ob_start();
        imagepng($large);
        $this->send('GET', '/profile');
        $this->post('/profile', $form, '/profile', ['avatar' => $this->upload('baru.png', (string) ob_get_clean())]);
        $this->assertFileDoesNotExist($this->base . '/storage/app/private/' . $first);
        $size = getimagesizefromstring((string) $this->send('GET', '/profile/photo')->getBody());
        $this->assertSame([512, 512], [$size[0] ?? 0, $size[1] ?? 0]);
    }

    public function test_changing_the_password_ends_other_sessions_but_not_this_one(): void
    {
        $this->register();
        $other = $this->cookies;
        $this->cookies = [];
        $this->send('GET', '/login');
        $this->post('/login', ['email' => 'budi@toko.test', 'password' => 'rahasia123', 'remember' => '1']);
        $this->send('GET', '/account/security');

        $new = ['password' => 'baru-sekali-9', 'password_confirmation' => 'baru-sekali-9'];
        $this->post('/account/password', ['current_password' => 'salah-sekali'] + $new, '/account/security');
        $this->assertStringContainsString('Password salah', (string) $this->send('GET', '/account/security')->getBody());

        $this->assertRedirect('/account/security', $this->post('/account/password', ['current_password' => 'rahasia123'] + $new));
        unset($this->cookies['exora_session']);
        $this->assertSame(200, $this->send('GET', '/dashboard')->getStatusCode(), 'this browser stays remembered');

        $this->cookies = $other;
        $this->assertRedirect('/login', $this->send('GET', '/dashboard'));
    }

    public function test_logging_out_other_devices_keeps_the_password(): void
    {
        $this->register();
        $other = $this->cookies;
        $this->cookies = [];
        $this->send('GET', '/login');
        $this->post('/login', ['email' => 'budi@toko.test', 'password' => 'rahasia123']);
        $this->send('GET', '/account/security');

        $this->assertRedirect('/account/security', $this->post('/account/logout-others', ['logout_password' => 'rahasia123']));
        $this->assertSame(200, $this->send('GET', '/dashboard')->getStatusCode());
        $here = $this->cookies;

        $this->cookies = $other;
        $this->assertRedirect('/login', $this->send('GET', '/dashboard'));
        $this->send('GET', '/login');
        $this->assertRedirect('/dashboard', $this->post('/login', ['email' => 'budi@toko.test', 'password' => 'rahasia123']));
        $this->assertNotSame($here, $this->cookies);
    }

    public function test_deleting_the_account_needs_the_password_and_is_rate_limited(): void
    {
        $this->register();
        $this->send('GET', '/account/security');

        for ($i = 0; $i < 5; $i++) {
            $this->post('/account/delete', ['delete_password' => 'salah-sekali'], '/account/security');
        }

        $this->post('/account/delete', ['delete_password' => 'rahasia123'], '/account/security');
        $this->assertStringContainsString('Terlalu banyak percobaan', (string) $this->send('GET', '/account/security')->getBody());
        $this->assertSame(1, $this->connection()->table('users')->count());

        $this->delete($this->base . '/storage/rate-limits');
        $this->assertRedirect('/login', $this->post('/account/delete', ['delete_password' => 'rahasia123']));
        $this->assertStringContainsString('sudah dihapus', (string) $this->send('GET', '/login')->getBody());
        $this->assertSame(0, $this->connection()->table('users')->count());
        $this->assertRedirect('/login', $this->send('GET', '/dashboard'));
    }

    public function test_with_verification_on_the_dashboard_waits_for_the_emailed_link(): void
    {
        file_put_contents($this->base . '/.env', "AUTH_VERIFY_EMAIL=true\n", FILE_APPEND);
        Dotenv::clear();
        $this->register();

        $this->assertRedirect('/email/verify', $this->send('GET', '/dashboard'));
        $this->assertStringContainsString('budi@toko.test', (string) $this->send('GET', '/email/verify')->getBody());
        $this->assertSame(200, $this->send('GET', '/profile')->getStatusCode());
        $token = $this->verificationToken();

        // Signed out, the link asks to log in and stays usable.
        $mine = $this->cookies;
        $this->cookies = [];
        $this->assertRedirect('/login', $this->send('GET', '/email/verify/' . $token));
        $this->assertNull($this->userRow()['email_verified_at']);
        $this->cookies = $mine;

        $this->assertRedirect('/dashboard', $this->send('GET', '/email/verify/' . $token));
        $this->assertSame(200, $this->send('GET', '/dashboard')->getStatusCode());

        // A new address must be proven again.
        $this->send('GET', '/profile');
        $this->post('/profile', ['name' => 'Budi', 'email' => 'baru@toko.test', 'profile_password' => 'rahasia123'], '/profile');
        $this->assertNull($this->userRow()['email_verified_at']);
        $this->assertRedirect('/email/verify', $this->send('GET', '/dashboard'));
        $this->assertNotSame($token, $this->verificationToken());

        // A reset link arrives by email, so it proves the address too.
        $this->cookies = [];
        $this->send('GET', '/forgot-password');
        $this->post('/forgot-password', ['email' => 'baru@toko.test']);
        preg_match('#reset-password/([a-f0-9]{64})#', $this->mailLog(), $match);
        $this->send('GET', '/reset-password/' . ($match[1] ?? ''));
        $this->post('/reset-password', ['token' => $match[1] ?? '', 'email' => 'baru@toko.test', 'password' => 'baru-sekali-9', 'password_confirmation' => 'baru-sekali-9']);
        $this->assertNotNull($this->userRow()['email_verified_at']);
    }

    public function test_two_factor_asks_for_a_code_that_works_once(): void
    {
        file_put_contents($this->base . '/.env', "AUTH_TWO_FACTOR=true\nAPP_KEY=base64:" . base64_encode(str_repeat('k', 32)) . "\n", FILE_APPEND);
        Dotenv::clear();
        $this->register();

        // Set up: the password first, then a code from the "app".
        $this->send('GET', '/account/security');
        $this->assertRedirect('/account/two-factor', $this->post('/account/two-factor', ['two_factor_password' => 'rahasia123'], '/account/security'));
        $page = (string) $this->send('GET', '/account/two-factor')->getBody();
        $this->assertStringContainsString('<svg', $page);
        $this->assertSame(1, preg_match('#<code>([A-Z2-7 ]{39})</code>#', $page, $match));
        $secret = str_replace(' ', '', $match[1] ?? '');
        $this->assertStringNotContainsString($secret, (string) json_encode($this->connection()->table('two_factor_secrets')->first()));

        $step = intdiv(time(), Totp::PERIOD);
        $this->post('/account/two-factor/confirm', ['code' => Totp::code($secret, $step - 1)], '/account/two-factor');
        $security = (string) $this->send('GET', '/account/security')->getBody();
        preg_match_all('#<code>([0-9a-f]{5}-[0-9a-f]{5})</code>#', $security, $codes);
        $this->assertCount(8, $codes[1]);
        $backup = $codes[1][0];

        // The password alone no longer opens anything.
        $this->post('/logout');
        $this->cookies = [];
        $this->send('GET', '/login');
        $this->assertRedirect('/two-factor', $this->post('/login', ['email' => 'budi@toko.test', 'password' => 'rahasia123']));
        $this->assertRedirect('/login', $this->send('GET', '/dashboard'));
        $this->assertSame(200, $this->send('GET', '/two-factor')->getStatusCode());

        // The code used to set up does not work again; a newer one does, once.
        $this->post('/two-factor', ['code' => Totp::code($secret, $step - 1)], '/two-factor');
        $this->assertRedirect('/login', $this->send('GET', '/dashboard'));
        $this->send('GET', '/two-factor');
        $this->assertRedirect('/dashboard', $this->post('/two-factor', ['code' => Totp::code($secret, $step)]));

        foreach ([['/dashboard', $backup], ['/two-factor', $backup]] as [$expected, $code]) {
            $this->cookies = [];
            $this->send('GET', '/login');
            $this->post('/login', ['email' => 'budi@toko.test', 'password' => 'rahasia123']);
            $this->send('GET', '/two-factor');
            $response = $this->post('/two-factor', ['code' => $code], '/two-factor');
            $this->assertRedirect($expected, $response);
        }

        // Guessing is stopped for the account.
        for ($i = 0; $i < 6; $i++) {
            $this->post('/two-factor', ['code' => 'aaaaa-bbbbb'], '/two-factor');
        }

        $this->assertStringContainsString('Terlalu banyak percobaan', (string) $this->send('GET', '/two-factor')->getBody());
    }

    public function test_without_a_password_step_the_code_page_sends_you_to_login(): void
    {
        $this->assertRedirect('/login', $this->send('GET', '/two-factor'));
    }

    private function mailLog(): string
    {
        return (string) file_get_contents((glob($this->base . '/storage/logs/*.log') ?: [''])[0]);
    }

    private function verificationToken(): string
    {
        preg_match_all('#https://toko\.test/email/verify/([a-f0-9]{64})#', $this->mailLog(), $matches);

        return $matches[1] === [] ? '' : $matches[1][count($matches[1]) - 1];
    }

    /**
     * @return array<string, mixed>
     */
    private function userRow(): array
    {
        return $this->connection()->table('users')->first() ?? [];
    }

    private function sessionFiles(): string
    {
        $contents = '';

        foreach (glob($this->base . '/storage/sessions/*') ?: [] as $file) {
            $contents .= (string) file_get_contents($file);
        }

        return $contents;
    }

    private function upload(string $name, string $contents): UploadedFile
    {
        $path = $this->base . '/storage/upload-' . uniqid();
        file_put_contents($path, $contents);

        return new UploadedFile($path, $name, 'image/png', strlen($contents), UPLOAD_ERR_OK);
    }

    private string $address = '127.0.0.1';

    private function register(): ResponseInterface
    {
        $this->send('GET', '/register');

        return $this->post('/register', ['name' => 'Budi', 'email' => 'budi@toko.test', 'password' => 'rahasia123', 'password_confirmation' => 'rahasia123']);
    }

    /**
     * A form post with the CSRF token of the last page seen.
     *
     * @param array<string, string> $data
     * @param array<string, UploadedFile> $files
     */
    private function post(string $uri, array $data = [], string $referer = '/', array $files = []): ResponseInterface
    {
        return $this->send('POST', $uri, $data + ['_token' => $this->token], $referer, $files);
    }

    private string $token = '';

    /**
     * @param array<string, string> $data
     * @param array<string, UploadedFile> $files
     */
    private function send(string $method, string $uri, array $data = [], string $referer = '/', array $files = []): ResponseInterface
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
        $kernel->aliasMiddleware(['ability' => \Exora\Auth\Middleware\EnsureTokenCan::class, 'confirm' => \Exora\Auth\Middleware\ConfirmPassword::class, 'signed' => \Exora\Http\Middleware\ValidateSignature::class, 'admin' => \Exora\Auth\Middleware\EnsureUserIsAdmin::class, 'auth' => Authenticate::class, 'guest' => RedirectIfAuthenticated::class, 'verified' => EnsureEmailIsVerified::class]);

        $response = $kernel->handle(Request::create($uri, $method, $data, $this->cookies, $files, ['HTTP_REFERER' => $referer, 'REMOTE_ADDR' => $this->address]));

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
        // Earlier applications hold database connections until collected, and
        // a server allows only so many.
        gc_collect_cycles();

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
