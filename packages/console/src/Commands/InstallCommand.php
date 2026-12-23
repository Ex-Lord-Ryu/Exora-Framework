<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Crypto\Encrypter;
use Exora\Core\Env\Dotenv;
use Exora\Core\Support\Locale;
use Exora\Database\DatabaseHint;
use Exora\Database\DatabaseManager;
use Exora\Database\DB;
use Exora\Database\Migrations\Migrator;
use Exora\Database\Orm\Model;
use Exora\Database\Schema;

/**
 * Set a new project up: what kind it is, which database, then migrate.
 *
 *   php exora install
 *   php exora install --preset=auth|web|api --db=sqlite|mysql|pgsql
 *
 * The kinds other than "auth" are made by removing files, as listed in the
 * project's install/presets.php. That list is deleted once a kind has been
 * chosen, so running install again never removes anything.
 */
class InstallCommand extends DatabaseCommand
{
    protected string $name = 'install';

    protected string $description = 'Set up a project (--preset=auth|web|api, --db=sqlite|mysql|pgsql)';

    private const DATABASES = ['sqlite', 'mysql', 'pgsql'];

    private const PORTS = ['mysql' => '3306', 'pgsql' => '5432'];

    /** @var resource|null */
    private $stdin;

    /**
     * @param resource|null $stdin where answers are read from
     * @param bool|null $interactive null: ask only when stdin is a terminal
     */
    public function __construct($stdin = null, private ?bool $interactive = null)
    {
        $this->stdin = $stdin;
    }

    public function handle(Input $input, Output $output): int
    {
        $interactive = !$input->hasOption('no-interaction') && !$input->hasOption('n') && ($this->interactive ?? $this->isTerminal());
        $this->ensureEnvFile();

        $presets = $this->presets();
        $preset = $this->option($input, 'preset', ['auth', 'web', 'api']);

        if ($preset !== null && $preset !== 'auth' && $presets === null) {
            throw new \RuntimeException(Locale::choose(
                'Jenis proyek sudah dipilih sebelumnya dan tidak diubah lagi.',
                'The project kind was already chosen and is not changed again.',
            ));
        }

        $chosen = $preset !== null;

        if ($preset === null && $presets !== null && $interactive) {
            $preset = $this->choose($output, Locale::choose('Jenis proyek', 'Project kind'), [
                'auth' => Locale::choose('Pakai auth: daftar, masuk, dasbor, profil', 'With accounts: register, log in, dashboard, profile'),
                'web' => Locale::choose('Tanpa auth: tampilan saja', 'Without accounts: pages only'),
                'api' => Locale::choose('Polos: satu route web dan /api/health', 'Plain: one web route and /api/health'),
            ], 'auth');
            $chosen = true;
        }

        $preset ??= 'auth';

        // The connection is tried before anything is changed.
        $settings = $this->database($input, $output, $interactive);

        if ($settings === null) {
            return 1;
        }

        [$driver, $env, $manager] = $settings;
        $this->writeEnv($env);

        if ($presets !== null) {
            if ($preset !== 'auth') {
                $this->apply($presets[$preset] ?? throw new \RuntimeException("install/presets.php has no [{$preset}]."));
            }

            // Without a choice the list stays, so one can still be made.
            if ($chosen) {
                $this->remove($this->app()->basePath('install'));
            }
        }

        $this->migrate($output, $manager);

        if ($interactive && $preset === 'auth' && $this->isLocal() && class_exists('Database\\Seeders\\DatabaseSeeder')) {
            if ($this->ask($output, Locale::choose('Buat akun contoh? (y/t)', 'Create a sample account? (y/n)'), Locale::choose('t', 'n')) === 'y') {
                (new SeedCommand())->handle($input, $output);
            }
        }

        $output->newLine();
        $output->success(Locale::choose(
            "Proyek siap ({$preset}, {$driver}). Jalankan: php exora serve",
            "The project is ready ({$preset}, {$driver}). Run: php exora serve",
        ));

        if (!$chosen && $presets !== null) {
            $output->writeln(Locale::choose(
                'Ini pilihan bawaan. Untuk memilih jenis atau database lain: php exora install',
                'These are the defaults. To choose another kind or database: php exora install',
            ));
        }

        return 0;
    }

    /**
     * @return array{0: string, 1: array<string, string>, 2: DatabaseManager}|null
     */
    private function database(Input $input, Output $output, bool $interactive): ?array
    {
        $current = (string) Dotenv::get('DB_CONNECTION', 'sqlite');
        $driver = $this->option($input, 'db', self::DATABASES);

        if ($driver === null && $interactive) {
            $driver = $this->choose($output, 'Database', [
                'sqlite' => Locale::choose('SQLite: satu file, langsung jalan', 'SQLite: a single file, works right away'),
                'mysql' => 'MySQL / MariaDB',
                'pgsql' => 'PostgreSQL',
            ], in_array($current, self::DATABASES, true) ? $current : 'sqlite');
        }

        $driver ??= $current;

        if (!in_array($driver, self::DATABASES, true)) {
            throw new \RuntimeException("Unknown database [{$driver}].");
        }

        if (!extension_loaded('pdo_' . $driver)) {
            $output->error((string) DatabaseHint::for('could not find driver', $driver));

            return null;
        }

        for ($attempt = 1; ; $attempt++) {
            [$env, $config] = $this->settings($output, $driver, $current, $interactive);
            $manager = new DatabaseManager(['default' => $driver, 'connections' => [$driver => $config]]);

            try {
                $manager->connection()->pdo();

                return [$driver, $env, $manager];
            } catch (\Throwable $e) {
                $output->error($e->getMessage());
                $hint = DatabaseHint::for($e->getMessage(), $driver);

                if ($hint !== null) {
                    $output->writeln($hint);
                }

                if (!$interactive || $attempt >= 3) {
                    $output->writeln(Locale::choose('Tidak ada yang diubah.', 'Nothing was changed.'));

                    return null;
                }
            }
        }
    }

    /**
     * @return array{0: array<string, string>, 1: array<string, mixed>} .env lines and connection config
     */
    private function settings(Output $output, string $driver, string $current, bool $interactive): array
    {
        if ($driver === 'sqlite') {
            // A DB_DATABASE left from a server database is not a file name.
            $file = $current === 'sqlite' ? (string) Dotenv::get('DB_DATABASE', '') : '';
            $path = $file !== '' ? $file : $this->app()->basePath('storage' . DIRECTORY_SEPARATOR . 'database.sqlite');

            if (!is_file($path) && $path !== ':memory:') {
                @touch($path);
            }

            $env = ['DB_CONNECTION' => 'sqlite'] + ($current === 'sqlite' ? [] : ['DB_DATABASE' => '']);

            return [$env, ['driver' => 'sqlite', 'database' => $path]];
        }

        $same = $current === $driver;
        $defaults = [
            'DB_HOST' => '127.0.0.1',
            'DB_PORT' => self::PORTS[$driver],
            'DB_DATABASE' => 'exora',
            'DB_USERNAME' => $driver === 'mysql' ? 'root' : 'postgres',
            'DB_PASSWORD' => '',
        ];
        $env = ['DB_CONNECTION' => $driver];

        foreach ($defaults as $key => $default) {
            // Values meant for another kind of server are not offered again.
            $value = (string) Dotenv::get($key, '');
            $value = $value !== '' && ($same || $current === 'sqlite') ? $value : $default;

            if ($interactive) {
                $value = $key === 'DB_PASSWORD'
                    ? $this->secret($output, $key, $value)
                    : $this->ask($output, $key, $value);
            }

            $env[$key] = $value;
        }

        return [$env, [
            'driver' => $driver,
            'host' => $env['DB_HOST'],
            'port' => $env['DB_PORT'],
            'database' => $env['DB_DATABASE'],
            'username' => $env['DB_USERNAME'],
            'password' => $env['DB_PASSWORD'],
        ] + ($driver === 'mysql' ? ['charset' => 'utf8mb4'] : [])];
    }

    private function migrate(Output $output, DatabaseManager $manager): void
    {
        // Migrations use the Schema facade, so it must point at the new database.
        DB::setManager($manager);
        Schema::setManager($manager);
        Model::setConnectionResolver($manager);
        $this->app()->instance(DatabaseManager::class, $manager);

        $ran = (new Migrator($manager->connection(), $this->app()->basePath('database' . DIRECTORY_SEPARATOR . 'migrations')))->run();

        foreach ($ran as $migration) {
            $output->writeln("Migrated: {$migration}");
        }
    }

    private function ensureEnvFile(): void
    {
        $env = $this->app()->environmentPath();

        if (!is_file($env)) {
            $example = $this->app()->basePath('.env.example');

            if (is_file($example)) {
                copy($example, $env);
            } else {
                file_put_contents($env, "APP_KEY=\n");
            }

            Dotenv::load($env);
        }

        if (preg_match('/^APP_KEY=\s*$/m', (string) file_get_contents($env)) === 1) {
            $this->writeEnv(['APP_KEY' => 'base64:' . Encrypter::generateKey()]);
        }
    }

    /**
     * Change these keys in .env; a commented line for a key is taken into use.
     *
     * @param array<string, string> $values
     */
    private function writeEnv(array $values): void
    {
        $path = $this->app()->environmentPath();
        $content = (string) file_get_contents($path);

        foreach ($values as $key => $value) {
            // Quoted when needed, so spaces, "#", and quotes survive.
            $written = preg_match('#^[A-Za-z0-9_./:@+=-]*$#', $value) === 1
                ? $value
                : '"' . addcslashes($value, "\\\"\n\r") . '"';
            $line = $key . '=' . $written;
            $count = 0;

            foreach (['/^' . $key . '=[^\r\n]*/m', '/^#[ \t]*' . $key . '=[^\r\n]*/m'] as $pattern) {
                $content = (string) preg_replace_callback($pattern, static fn (): string => $line, $content, 1, $count);

                if ($count > 0) {
                    break;
                }
            }

            if ($count === 0) {
                $content = rtrim($content, "\r\n") . "\n" . $line . "\n";
            }

            Dotenv::set($key, $value);
        }

        if (file_put_contents($path, $content, LOCK_EX) === false) {
            throw new \RuntimeException("Unable to write [{$path}].");
        }
    }

    /**
     * @return array<string, array{delete?: list<string>, replace?: array<string, string>}>|null
     */
    private function presets(): ?array
    {
        $file = $this->app()->basePath('install' . DIRECTORY_SEPARATOR . 'presets.php');

        if (!is_file($file)) {
            return null;
        }

        $presets = require $file;

        return is_array($presets) ? $presets : null;
    }

    /**
     * @param array{delete?: list<string>, replace?: array<string, string>} $preset
     */
    private function apply(array $preset): void
    {
        foreach ($preset['replace'] ?? [] as $target => $source) {
            if (!copy($this->inProject($source), $this->inProject($target))) {
                throw new \RuntimeException("Unable to write [{$target}].");
            }
        }

        foreach ($preset['delete'] ?? [] as $path) {
            $this->remove($this->inProject($path));
        }
    }

    private function inProject(string $path): string
    {
        $parts = explode('/', str_replace('\\', '/', $path));

        if ($path === '' || str_starts_with($path, '/') || str_contains($path, ':') || array_intersect($parts, ['', '.', '..']) !== []) {
            throw new \RuntimeException("Unsafe path in install/presets.php: [{$path}].");
        }

        return $this->app()->basePath(implode(DIRECTORY_SEPARATOR, $parts));
    }

    private function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            unlink($path);

            return;
        }

        if (!is_dir($path)) {
            return;
        }

        foreach (scandir($path) ?: [] as $item) {
            if ($item !== '.' && $item !== '..') {
                $this->remove($path . DIRECTORY_SEPARATOR . $item);
            }
        }

        rmdir($path);
    }

    /**
     * @param list<string> $allowed
     */
    private function option(Input $input, string $name, array $allowed): ?string
    {
        $value = $input->option($name);

        if ($value === null) {
            return null;
        }

        if (!is_string($value) || !in_array($value, $allowed, true)) {
            throw new \RuntimeException("--{$name}=" . implode('|', $allowed));
        }

        return $value;
    }

    /**
     * @param array<string, string> $choices value => description
     */
    private function choose(Output $output, string $question, array $choices, string $default): string
    {
        $values = array_keys($choices);
        $output->newLine();
        $output->writeln($question . ':');

        foreach (array_values($choices) as $index => $description) {
            $output->writeln('  ' . ($index + 1) . ') ' . $description);
        }

        while (true) {
            $answer = $this->ask($output, Locale::choose('Pilihan', 'Choice'), (string) (array_search($default, $values, true) + 1));

            if (isset($values[(int) $answer - 1])) {
                return $values[(int) $answer - 1];
            }

            if (in_array($answer, $values, true)) {
                return $answer;
            }

            if (feof($this->input())) {
                return $default;
            }
        }
    }

    private function ask(Output $output, string $question, string $default = ''): string
    {
        fwrite($output->getStream(), $question . ($default !== '' ? " [{$default}]" : '') . ': ');
        $answer = trim((string) fgets($this->input()));

        return $answer === '' ? $default : $answer;
    }

    private function secret(Output $output, string $question, string $default): string
    {
        // Windows consoles have no simple way to hide what is typed.
        $hide = PHP_OS_FAMILY !== 'Windows' && $this->stdin === null;
        fwrite($output->getStream(), $question . ($default !== '' ? ' [' . Locale::choose('tetap', 'keep') . ']' : '') . ': ');

        if ($hide) {
            shell_exec('stty -echo');
        }

        $answer = rtrim((string) fgets($this->input()), "\r\n");

        if ($hide) {
            shell_exec('stty echo');
            $output->newLine();
        }

        return $answer === '' ? $default : $answer;
    }

    /**
     * @return resource
     */
    private function input()
    {
        return $this->stdin ?? STDIN;
    }

    private function isTerminal(): bool
    {
        return getenv('COMPOSER_NO_INTERACTION') === false && defined('STDIN') && stream_isatty(STDIN);
    }

    private function isLocal(): bool
    {
        return (string) Dotenv::get('APP_ENV', 'production') === 'local';
    }
}
