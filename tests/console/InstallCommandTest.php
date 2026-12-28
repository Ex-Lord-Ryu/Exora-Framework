<?php

declare(strict_types=1);

namespace Exora\Tests\Console;

use Exora\Console\Commands\DoctorCommand;
use Exora\Console\Commands\InstallCommand;
use Exora\Console\Commands\SeedCommand;
use Exora\Console\Commands\StorageLinkCommand;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Console\Support\Git;
use Exora\Console\Support\StrictTypes;
use Exora\Console\Support\Stub;
use Exora\Console\Support\Stubs;
use Exora\Core\Application;
use Exora\Core\DefaultProviders;
use Exora\Core\Env\Dotenv;
use Exora\Database\Connection;
use Exora\Database\DatabaseCreator;
use Exora\Database\DatabaseException;
use Exora\Database\DatabaseHint;
use Exora\Database\DB;
use Exora\Database\Orm\Model;
use Exora\Database\Schema;
use Exora\Http\HttpKernel;
use Exora\Http\Request;
use Exora\Http\Router\Router;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * "php exora install" on a copy of the skeleton, as a new project would be.
 */
class InstallCommandTest extends TestCase
{
    private string $base;

    private static \Closure $autoloader;

    public static function setUpBeforeClass(): void
    {
        self::$autoloader = static function (string $class): void {
            foreach (['App\\' => '/skeleton/app/', 'Database\\Seeders\\' => '/skeleton/database/seeders/'] as $prefix => $directory) {
                if (str_starts_with($class, $prefix)) {
                    $file = dirname(__DIR__, 2) . $directory . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

                    if (is_file($file)) {
                        require $file;
                    }
                }
            }
        };
        spl_autoload_register(self::$autoloader);
    }

    public static function tearDownAfterClass(): void
    {
        spl_autoload_unregister(self::$autoloader);
    }

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/exora-install-' . uniqid();
        $this->copy(dirname(__DIR__, 2) . '/skeleton', $this->base);
        @unlink($this->base . '/.env');
        @unlink($this->base . '/storage/database.sqlite');
        Dotenv::clear();
    }

    protected function tearDown(): void
    {
        $this->forget();
        $this->delete($this->base);
    }

    /**
     * @return iterable<string, array{string, int, int}> preset, status of /login, tables
     */
    public static function presets(): iterable
    {
        yield 'with accounts' => ['auth', 200, 1];
        yield 'pages only' => ['web', 404, 0];
        yield 'plain' => ['api', 404, 0];
    }

    #[DataProvider('presets')]
    public function test_each_kind_of_project_runs(string $preset, int $login, int $userTables): void
    {
        [$code, $output] = $this->command(new InstallCommand(interactive: false), "--preset={$preset}");

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString("({$preset}, sqlite)", $output);
        $this->assertMatchesRegularExpression('#^APP_KEY=base64:.{40,}#m', (string) file_get_contents($this->base . '/.env'));
        $this->assertDirectoryDoesNotExist($this->base . '/install');
        $this->assertSame($userTables, count((array) glob($this->base . '/database/migrations/*_create_users_table.php')));

        foreach (['/' => 200, '/api/health' => 200, '/login' => $login] as $uri => $status) {
            $this->assertSame($status, $this->httpStatus($uri), "{$preset} {$uri}");
        }

        // Every view that is left still renders.
        if ($preset === 'web') {
            $this->assertSame(200, $this->httpStatus('/about'));
        }

        [$code, $output] = $this->command(new DoctorCommand());
        $this->assertSame(0, $code, $output);
    }

    public function test_defaults_remove_nothing_and_a_later_choice_still_works(): void
    {
        [$code, $output] = $this->command(new InstallCommand(interactive: false));
        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('(auth, sqlite)', $output);
        $this->assertFileExists($this->base . '/install/presets.php');
        $this->assertFileExists($this->base . '/routes/auth.php');

        [$code] = $this->command(new InstallCommand(interactive: false), '--preset=web');
        $this->assertSame(0, $code);
        $this->assertFileDoesNotExist($this->base . '/routes/auth.php');

        // Once chosen, running install again removes nothing more.
        [$code, $output] = $this->command(new InstallCommand(interactive: false), '--preset=api');
        $this->assertSame(1, $code, $output);
        $this->assertFileExists($this->base . '/resources/views/home.exo.php');
    }

    public function test_answers_are_asked_in_a_terminal(): void
    {
        $answers = fopen('php://memory', 'r+b');
        $this->assertNotFalse($answers);
        // Language: the default; kind: the second; database: the default.
        fwrite($answers, "\n2\n\n");
        rewind($answers);

        [$code, $output] = $this->command(new InstallCommand($answers, true));

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('(web, sqlite)', $output);
    }

    public function test_the_sample_account_is_only_for_local_and_has_no_fixed_password(): void
    {
        $this->command(new InstallCommand(interactive: false));
        ob_start();
        $this->command(new SeedCommand());
        $this->command(new SeedCommand());
        $first = (string) ob_get_clean();
        $this->assertMatchesRegularExpression('/Password: [a-f0-9]{12}/', $first);
        $this->assertStringContainsString('sudah ada', $first);
        $this->boot();
        $this->assertSame(1, DB::table('users')->count());

        DB::table('users')->delete();
        $env = $this->base . '/.env';
        file_put_contents($env, str_replace('APP_ENV=local', 'APP_ENV=production', (string) file_get_contents($env)));
        ob_start();
        $this->command(new SeedCommand(), '--force');
        $this->assertStringContainsString('hanya dibuat', (string) ob_get_clean());
        $this->boot();
        $this->assertSame(0, DB::table('users')->count());
    }

    public function test_a_database_that_cannot_be_reached_changes_nothing(): void
    {
        if (!extension_loaded('pdo_mysql')) {
            $this->markTestSkipped('ext-pdo_mysql is not enabled.');
        }

        file_put_contents($this->base . '/.env', "APP_KEY=\nDB_CONNECTION=mysql\nDB_HOST=127.0.0.1\nDB_PORT=1\n");
        [$code, $output] = $this->command(new InstallCommand(interactive: false), '--preset=api');

        $this->assertSame(1, $code);
        $this->assertStringContainsString('Server database tidak bisa dihubungi', $output);
        $this->assertFileExists($this->base . '/routes/auth.php');
        $this->assertFileExists($this->base . '/install/presets.php');
    }

    public function test_a_password_with_spaces_and_quotes_survives_the_env_file(): void
    {
        $password = 'a b # "c" \\ $d';
        $command = new InstallCommand(interactive: false);
        $this->boot();
        file_put_contents($this->base . '/.env', "APP_KEY=x\n# DB_PASSWORD=\n");

        (new \ReflectionMethod($command, 'writeEnv'))->invoke($command, ['DB_PASSWORD' => $password]);

        $this->assertSame($password, Dotenv::parse((string) file_get_contents($this->base . '/.env'))['DB_PASSWORD']);
    }

    public function test_storage_link_serves_only_public_files(): void
    {
        [$code, $output] = $this->command(new StorageLinkCommand());
        $this->assertSame(0, $code, $output);
        file_put_contents($this->base . '/storage/app/public/a.txt', 'isi');
        $this->assertSame('isi', file_get_contents($this->base . '/public/storage/a.txt'));
        [$code, $output] = $this->command(new StorageLinkCommand());
        $this->assertSame(0, $code, $output . ' link=' . realpath($this->base . '/public/storage') . ' target=' . realpath($this->base . '/storage/app/public'));

        $link = $this->base . '/public/storage';
        PHP_OS_FAMILY === 'Windows' ? rmdir($link) : unlink($link);
    }

    public function test_a_failed_connection_offers_another_database(): void
    {
        $this->unreachable();
        // Language, kind, MySQL; it fails; then "another database", SQLite.
        [$code, $output] = $this->answer("\n2\n2\n4\n1\n", '--db-port=1', '--db-name=toko');

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('(web, sqlite)', $output);
        $this->assertSame(1, substr_count($output, 'Server database tidak bisa dihubungi'), 'advice once');
        $this->assertStringContainsString('DB_CONNECTION=sqlite', (string) file_get_contents($this->base . '/.env'));
    }

    public function test_running_out_of_answers_quits_without_changing_anything(): void
    {
        $this->unreachable();
        [$code, $output] = $this->answer("\n2\n2\n", '--db-port=1', '--db-name=toko');

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('Tidak ada yang diubah', $output);
        $this->assertFileExists($this->base . '/routes/auth.php');
        $this->assertStringNotContainsString('toko', (string) file_get_contents($this->base . '/.env'));
    }

    /**
     * @return iterable<string, array{string, int}> driver, its number in the menu
     */
    public static function servers(): iterable
    {
        yield 'mysql' => ['mysql', 2];
        yield 'pgsql' => ['pgsql', 3];
    }

    #[DataProvider('servers')]
    public function test_a_missing_database_is_created_only_when_asked(string $driver, int $number): void
    {
        $server = json_decode((string) getenv('EXORA_TEST_' . strtoupper($driver)), true);

        if (!is_array($server)) {
            $this->markTestSkipped('EXORA_TEST_' . strtoupper($driver) . ' is not set.');
        }

        $name = 'exora_new_' . bin2hex(random_bytes(4));
        $server['driver'] = $driver;
        $env = "APP_KEY=\nDB_CONNECTION={$driver}\nDB_HOST={$server['host']}\nDB_PORT={$server['port']}\n"
            . "DB_DATABASE={$name}\nDB_USERNAME={$server['username']}\nDB_PASSWORD={$server['password']}\n";
        file_put_contents($this->base . '/.env', $env);

        try {
            [$code, $output] = $this->command(new InstallCommand(interactive: false));
            $this->assertSame(1, $code, $output);
            $this->assertStringContainsString('--create-db', $output);

            // Language, kind, database: choosing it is enough to have it made.
            Dotenv::clear();
            [$code, $output] = $this->answer("\n2\n{$number}\n");
            $this->assertSame(0, $code, $output);
            $this->assertStringContainsString("Database \"{$name}\" dibuat", $output);
            $this->assertStringNotContainsString('DB_HOST', $output);
            $this->assertStringNotContainsString('Database belum ada', $output);

            // It now holds tables: a first setup asks before touching it again.
            $this->restorePresets();
            Dotenv::clear();
            [$code, $output] = $this->answer("\n2\n{$number}\n");
            $this->assertSame(0, $code, $output);
            $this->assertStringContainsString('sudah berisi tabel', $output);
            $this->assertStringContainsString('php exora migrate', $output);

            // Existing: connects, creates nothing.
            [$code, $output] = $this->command(new InstallCommand(interactive: false), '--create-db');
            $this->assertSame(0, $code, $output);
            $this->assertStringNotContainsString('dibuat.', $output);

            try {
                DatabaseCreator::create(['database' => $name] + $server);
                $this->fail('An existing database was created again.');
            } catch (\PDOException | DatabaseException) {
                $this->addToAssertionCount(1);
            }
        } finally {
            $this->forget();
            $admin = ['database' => $driver === 'pgsql' ? 'postgres' : ''] + $server;
            (new Connection($admin, 'drop'))->pdo()->exec("DROP DATABASE IF EXISTS {$name}");
        }
    }

    public function test_only_plain_database_names_are_created(): void
    {
        $this->assertTrue(DatabaseCreator::isSafeName('toko-saya_2'));

        foreach (['', 'a b', 'x`; DROP DATABASE y', '../x', str_repeat('a', 64)] as $name) {
            $this->assertFalse(DatabaseCreator::isSafeName($name), $name);
        }

        $this->expectException(DatabaseException::class);
        DatabaseCreator::create(['driver' => 'mysql', 'database' => 'a"b']);
    }

    private function restorePresets(): void
    {
        $this->copy(dirname(__DIR__, 2) . '/skeleton/install', $this->base . '/install');
    }

    private function unreachable(): void
    {
        if (!extension_loaded('pdo_mysql')) {
            $this->markTestSkipped('ext-pdo_mysql is not enabled.');
        }
    }

    /**
     * @return array{int, string}
     */
    private function answer(string $answers, string ...$arguments): array
    {
        $stream = fopen('php://memory', 'r+b');
        $this->assertNotFalse($stream);
        fwrite($stream, $answers);
        rewind($stream);

        return $this->command(new InstallCommand($stream, true), ...$arguments);
    }

    public function test_new_projects_have_no_strict_types_unless_asked(): void
    {
        $files = ['routes/web.php', 'app/Http/Controllers/HomeController.php', 'public/index.php', 'exora', 'lang/id.php'];

        foreach ($files as $file) {
            $this->assertStringNotContainsString('strict_types', (string) file_get_contents($this->base . '/' . $file), $file);
        }

        [$code, $output] = $this->command(new InstallCommand(interactive: false), '--preset=web', '--strict');
        $this->assertSame(0, $code, $output);

        foreach ($files as $file) {
            // Git on Windows checks files out with CRLF.
            $this->assertSame(1, preg_match_all('/^declare\(strict_types=1\);\r?$/m', (string) file_get_contents($this->base . '/' . $file)), $file);
        }

        $this->assertStringContainsString("'strict' => true", (string) file_get_contents($this->base . '/config/app.php'));
        $this->assertStringNotContainsString('strict_types', (string) file_get_contents($this->base . '/resources/views/home.exo.php'));

        // A second run changes nothing.
        [$code, $output] = $this->command(new InstallCommand(interactive: false), '--strict');
        $this->assertSame(0, $code, $output);
    }

    public function test_generators_follow_the_project(): void
    {
        $this->boot();
        $this->assertStringNotContainsString('strict_types', Stub::render(Stubs::get('model'), []));
        file_put_contents($this->base . '/config/app.php', "<?php\n\nreturn ['strict' => true];\n");
        $this->boot();
        $this->assertStringContainsString("<?php\n\ndeclare(strict_types=1);", str_replace("\r", '', Stub::render(Stubs::get('model'), [])));
        // Projects from before the setting keep it.
        file_put_contents($this->base . '/config/app.php', "<?php\n\nreturn [];\n");
        $this->boot();
        $this->assertTrue(StrictTypes::enabled());
    }

    public function test_strict_mode_is_not_applied_to_a_project_already_set_up(): void
    {
        $this->command(new InstallCommand(interactive: false), '--preset=web');

        [$code, $output] = $this->command(new InstallCommand(interactive: false), '--strict');
        $this->assertNotSame(0, $code, $output);
        $this->assertStringNotContainsString('strict_types', (string) file_get_contents($this->base . '/routes/web.php'));
    }

    public function test_language_database_name_and_strict_mode_are_asked(): void
    {
        // English, pages only, SQLite, strict; no more answers: no repository.
        [$code, $output] = $this->answer("2\n2\n1\ny\n");

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('Strict mode?', $output);
        $this->assertStringContainsString('The project is ready (web, sqlite)', $output);
        $this->assertStringContainsString('APP_LOCALE=en', (string) file_get_contents($this->base . '/.env'));
        $this->assertStringContainsString('strict_types', (string) file_get_contents($this->base . '/routes/web.php'));
        $this->assertDirectoryDoesNotExist($this->base . '/.git');

        $command = new InstallCommand(interactive: false);
        $this->boot();
        $this->assertMatchesRegularExpression('/^exora_install_[a-z0-9]+$/', (string) (new \ReflectionMethod($command, 'databaseName'))->invoke($command));
    }

    public function test_a_git_repository_is_started_when_asked_and_leaves_secrets_out(): void
    {
        if (!Git::canStart($this->base)) {
            $this->markTestSkipped('git is not available.');
        }

        foreach (['GIT_AUTHOR_NAME' => 'Test', 'GIT_AUTHOR_EMAIL' => 'test@example.test', 'GIT_COMMITTER_NAME' => 'Test', 'GIT_COMMITTER_EMAIL' => 'test@example.test'] as $key => $value) {
            putenv("{$key}={$value}");
        }

        try {
            [$code, $output] = $this->command(new InstallCommand(interactive: false), '--preset=web', '--git');
            $this->assertSame(0, $code, $output);
            $this->assertStringContainsString('commit pertama', $output);
            $tracked = (string) shell_exec('git -C ' . escapeshellarg($this->base) . ' ls-files');
            $this->assertStringContainsString('composer.json', $tracked);
            $this->assertDoesNotMatchRegularExpression('/^(\.env|storage\/database\.sqlite|vendor\/.*)$/m', $tracked);
        } finally {
            foreach (['GIT_AUTHOR_NAME', 'GIT_AUTHOR_EMAIL', 'GIT_COMMITTER_NAME', 'GIT_COMMITTER_EMAIL'] as $key) {
                putenv($key);
            }
        }
    }

    public function test_answers_given_by_the_installer_are_not_asked_again(): void
    {
        $stream = fopen('php://memory', 'r+b');
        $this->assertNotFalse($stream);
        [$code, $output] = $this->command(new InstallCommand($stream, true), '--preset=web', '--lang=en', '--db=sqlite', '--no-strict', '--no-git', '--no-vibe', '--migrate');

        $this->assertSame(0, $code, $output);
        $this->assertStringNotContainsString('?', $output);
    }

    public function test_the_ai_setup_works_on_a_project_that_had_no_env_file_yet(): void
    {
        // The application started without .env, so its configuration still says "production".
        [$code, $output] = $this->command(new InstallCommand(), '--preset=web', '--db=sqlite', '--vibe', '--no-interaction');

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('exora:vibe:start', (string) file_get_contents($this->base . '/AGENTS.md'));
        $this->assertFileExists($this->base . '/.mcp.json');
    }

    public function test_a_new_project_gets_its_sample_account(): void
    {
        ob_start();
        // Language, kind, database, strict, repository, assistants, migrate, sample account.
        [$code, $output] = $this->answer("1\n1\n1\nn\nn\nn\ny\ny\n");
        $printed = (string) ob_get_clean();

        $this->assertSame(0, $code, $output);
        $this->assertMatchesRegularExpression('/Password: [a-f0-9]{12}/', $printed);
        $this->boot();
        $this->assertSame(1, DB::table('users')->count());
    }

    public function test_migrating_can_be_left_for_later(): void
    {
        [$code, $output] = $this->command(new InstallCommand(interactive: false), '--no-migrate');

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('php exora migrate', $output);
        $this->assertStringNotContainsString('_create_', $output);
    }

    public function test_errors_have_advice(): void
    {
        foreach (['SQLSTATE[HY000] [1045] Access denied', 'SQLSTATE[HY000] [1049] Unknown database', 'FATAL:  database "x" does not exist', 'SQLSTATE[HY000]: General error: 1 no such table: users', 'could not find driver'] as $message) {
            $this->assertNotNull(DatabaseHint::for($message, 'mysql'), $message);
        }

        $this->assertNull(DatabaseHint::for('syntax error', 'mysql'));
    }

    private function boot(): Application
    {
        $this->forget();
        $app = new Application($this->base);
        $app->registerProviders(DefaultProviders::all());
        $app->bootstrap();

        return $app;
    }

    private function forget(): void
    {
        Application::setInstance(null);
        DB::setManager(null);
        Schema::setManager(null);
        Model::setConnectionResolver(null);
        Dotenv::clear();
        gc_collect_cycles();
    }

    /**
     * @return array{0: int, 1: string}
     */
    private function command(\Exora\Console\Command $command, string ...$arguments): array
    {
        $this->boot();
        $stream = fopen('php://memory', 'r+b');
        $this->assertNotFalse($stream);
        $output = new Output($stream);

        try {
            $code = $command->handle(new Input(array_values(['exora', ...$arguments])), $output);
        } catch (\RuntimeException $e) {
            $code = 1;
            $output->error($e->getMessage());
        }

        rewind($stream);

        return [$code, (string) stream_get_contents($stream)];
    }

    private function httpStatus(string $uri): int
    {
        $app = $this->boot();
        $router = new Router();
        $app->instance(Router::class, $router);
        require $this->base . '/routes/web.php';
        require $this->base . '/routes/api.php';
        $kernel = new HttpKernel($app, $router);
        $kernel->aliasMiddleware(['guest' => PassThrough::class, 'auth' => PassThrough::class]);

        return $kernel->handle(Request::create($uri))->getStatusCode();
    }

    private function copy(string $from, string $to): void
    {
        mkdir($to, 0775, true);

        foreach (scandir($from) ?: [] as $item) {
            if (in_array($item, ['.', '..', 'vendor'], true)) {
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

            if (is_dir("$path/$item")) {
                $this->delete("$path/$item");
            } else {
                // Git's object files are read-only, which Windows enforces.
                @chmod("$path/$item", 0666);
                unlink("$path/$item");
            }
        }

        rmdir($path);
    }
}
