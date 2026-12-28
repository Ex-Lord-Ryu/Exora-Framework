<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Console\Support\Git;
use Exora\Console\Support\StrictTypes;
use Exora\Core\Config\Repository;
use Exora\Core\Crypto\Encrypter;
use Exora\Core\Env\Dotenv;
use Exora\Core\Support\Locale;
use Exora\Database\DatabaseCreator;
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
 *   php exora install --db=mysql --create-db     create a missing database
 *   php exora install --lang=en --strict --git --vibe
 *   php exora install --db=mysql --db-name=shop --db-user=shop --no-migrate
 *
 * For exora/installer, which asks first: --no-strict, --no-git, and
 * --no-ask-db (take the database settings as given).
 *
 * The kinds other than "auth" are made by removing files, as listed in the
 * project's install/presets.php. That list is deleted once a kind has been
 * chosen, so running install again never removes anything.
 */
class InstallCommand extends DatabaseCommand
{
    protected string $name = 'install';

    protected string $description = 'Set up a project (--preset, --db, --create-db, --migrate, --lang, --strict, --git, --vibe)';

    protected ?array $accepts = ['preset', 'db', 'lang', 'strict', 'no-strict', 'git', 'no-git', 'vibe', 'no-vibe', 'migrate', 'no-migrate', 'create-db', 'no-ask-db', 'db-host', 'db-port', 'db-name', 'db-user'];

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
        $this->readEnvironment();

        $presets = $this->presets();
        $preset = $this->option($input, 'preset', ['auth', 'web', 'api']);

        if ($preset !== null && $preset !== 'auth' && $presets === null) {
            throw new \RuntimeException(Locale::choose(
                'Jenis proyek sudah dipilih sebelumnya dan tidak diubah lagi.',
                'The project kind was already chosen and is not changed again.',
            ));
        }

        $chosen = $preset !== null;
        $strict = $this->configuredStrict();

        // Files already edited are not rewritten on a later run.
        if ($input->hasOption('strict') && $presets === null && !$strict) {
            throw new \RuntimeException(Locale::choose(
                'Mode ketat hanya dipilih saat proyek pertama kali disiapkan.',
                'Strict mode is only chosen when a project is first set up.',
            ));
        }

        // Asked first, so the other questions come in that language.
        $language = $this->language($input, $output, $interactive);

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

        $strictNow = $input->hasOption('strict');

        if (!$strictNow && !$strict && $presets !== null && $interactive && !$input->hasOption('no-strict')) {
            $strictNow = $this->confirm($output, Locale::choose(
                'Mode ketat? PHP menolak jenis data yang tidak pas',
                'Strict mode? PHP refuses values of the wrong type',
            ), false);
        }

        $strict = $strict || $strictNow;
        $git = Git::canStart($this->app()->basePath()) && ($input->hasOption('git') || ($interactive && !$input->hasOption('no-git') && $this->confirm(
            $output,
            Locale::choose('Buat repo Git?', 'Create a Git repository?'),
            false,
        )));

        $vibe = $this->isLocal() && ($input->hasOption('vibe') || ($interactive && $presets !== null && !$input->hasOption('no-vibe') && $this->confirm(
            $output,
            Locale::choose('Siapkan untuk asisten AI (AGENTS.md dan panduan)?', 'Prepare for AI assistants (AGENTS.md and a guide)?'),
            false,
        )));

        $migrate = $this->wantsMigration($input, $output, $interactive, $presets !== null, $manager, $driver);

        // Every question is answered; only now are files changed.
        $this->writeEnv($env + ($language === null ? [] : ['APP_LOCALE' => $language]));

        if ($presets !== null) {
            if ($preset !== 'auth') {
                $this->apply($presets[$preset] ?? throw new \RuntimeException("install/presets.php has no [{$preset}]."));
            }

            // Without a choice the list stays, so one can still be made.
            if ($chosen) {
                $this->remove($this->app()->basePath('install'));
            }
        }

        if ($strict) {
            $this->makeStrict();
        }

        $output->newLine();
        $output->task(Locale::choose("Menyambungkan database {$driver}", "Connecting to the {$driver} database"));
        $output->task(Locale::choose('Menulis pengaturan ke .env', 'Writing the settings to .env'));

        if ($presets !== null) {
            $output->task(Locale::choose("Menyiapkan berkas proyek ({$preset})", "Preparing the project files ({$preset})"));
        }

        if ($strict) {
            $output->task(Locale::choose('Menyalakan mode ketat', 'Turning strict mode on'));
        }
        $this->migrate($output, $manager, $migrate);

        if ($interactive && $migrate && $preset === 'auth' && $this->isLocal() && class_exists('Database\\Seeders\\DatabaseSeeder')) {
            if ($this->ask($output, Locale::choose('Buat akun contoh? (y/t)', 'Create a sample account? (y/n)'), Locale::choose('t', 'n')) === 'y') {
                (new SeedCommand())->handle($input, $output);
            }
        }

        // Before Git, so the first commit has it.
        if ($vibe) {
            $started = microtime(true);
            (new VibeEnableCommand())->handle($input, $output);
            $output->task(Locale::choose('Menyiapkan asisten AI', 'Preparing for AI assistants'), microtime(true) - $started);
        }

        if ($git) {
            $this->startRepository($output);
        }

        $output->newLine();
        $output->success(Locale::choose(
            "Proyek siap ({$preset}, {$driver}). Jalankan: php exora serve",
            "The project is ready ({$preset}, {$driver}). Run: php exora serve",
        ));

        if (!$migrate) {
            $output->writeln(Locale::choose(
                'Tabel belum dibuat. Sebelum dipakai: php exora migrate',
                'The tables are not there yet. Before using it: php exora migrate',
            ));
        }

        if (!$chosen && $presets !== null) {
            $output->writeln(Locale::choose(
                'Ini pilihan bawaan. Untuk memilih jenis atau database lain: php exora install',
                'These are the defaults. To choose another kind or database: php exora install',
            ));
        }

        return 0;
    }

    /**
     * The language of --lang or the answer, or null to leave .env as it is.
     * Messages from here on use it.
     */
    private function language(Input $input, Output $output, bool $interactive): ?string
    {
        $names = ['id' => 'Indonesia', 'en' => 'English'];

        foreach (glob($this->app()->basePath('lang' . DIRECTORY_SEPARATOR . '*.php')) ?: [] as $file) {
            $code = basename($file, '.php');

            if (Locale::isValid($code)) {
                $names[$code] ??= $code;
            }
        }

        $language = $this->option($input, 'lang', array_map('strval', array_keys($names)));
        $current = (string) Dotenv::get('APP_LOCALE', 'id');

        if ($language === null && $interactive) {
            $language = $this->choose($output, 'Bahasa / Language', $names, isset($names[$current]) ? $current : 'id');
        }

        if ($language !== null) {
            $config = $this->app()->make('config');

            if ($config instanceof Repository) {
                $config->set('app.locale', $language);
            }
        }

        return $language;
    }

    private function confirm(Output $output, string $question, bool $default): bool
    {
        $yes = Locale::choose('y', 'y');
        $no = Locale::choose('t', 'n');
        $answer = strtolower($this->ask($output, "{$question} ({$yes}/{$no})", $default ? $yes : $no));

        return $answer === 'y' || $answer === 'ya' || $answer === 'yes';
    }

    private function configuredStrict(): bool
    {
        $config = $this->app()->basePath('config' . DIRECTORY_SEPARATOR . 'app.php');

        return is_file($config) && preg_match("/'strict'\\s*=>\\s*true/", (string) file_get_contents($config)) === 1;
    }

    /**
     * Declare strict types in the project's PHP files, and remember it for
     * "make:".
     */
    private function makeStrict(): void
    {
        $files = [$this->app()->basePath('exora')];

        foreach (['app', 'bootstrap', 'config', 'database', 'lang', 'public', 'routes', 'tests'] as $directory) {
            $path = $this->app()->basePath($directory);

            if (!is_dir($path)) {
                continue;
            }

            $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS));

            foreach ($items as $item) {
                $name = (string) $item;

                // Not the templates, not cached config, and not through links.
                if (str_ends_with($name, '.php') && !str_ends_with($name, '.exo.php') && !is_link($name)
                    && !str_contains(str_replace('\\', '/', $name), '/bootstrap/cache/')) {
                    $files[] = $name;
                }
            }
        }

        foreach ($files as $file) {
            if (!is_file($file)) {
                continue;
            }

            $code = (string) file_get_contents($file);

            if (str_ends_with(str_replace('\\', '/', $file), '/config/app.php')) {
                $code = (string) preg_replace("/('strict'\\s*=>\\s*)false/", '${1}true', $code);
            }

            file_put_contents($file, StrictTypes::add($code));
        }

        $config = $this->app()->make('config');

        if ($config instanceof Repository) {
            $config->set('app.strict', true);
        }
    }

    private function startRepository(Output $output): void
    {
        $path = $this->app()->basePath();

        if (!Git::init($path)) {
            $output->error(Locale::choose('Repo Git tidak bisa dibuat.', 'The Git repository could not be created.'));

            return;
        }

        if (Git::commit($path, 'Initial commit')) {
            $output->task(Locale::choose('Membuat repo Git dan commit pertama', 'Creating the Git repository and first commit'));

            return;
        }

        $output->writeln(Locale::choose(
            'Repo Git dibuat, tetapi belum di-commit. Atur user.name dan user.email Git, lalu commit sendiri.',
            'Git repository created, but nothing is committed. Set your Git user.name and user.email, then commit.',
        ));
    }

    /**
     * A database name made from the project's folder.
     */
    private function databaseName(): string
    {
        $name = (string) preg_replace('/[^a-z0-9]+/', '_', strtolower(basename($this->app()->basePath())));
        $name = trim(substr($name, 0, 63), '_');

        return $name !== '' ? $name : 'exora';
    }

    /**
     * Find a database that works. Nothing is written until one does.
     *
     * @return array{0: string, 1: array<string, string>, 2: DatabaseManager}|null
     */
    private function database(Input $input, Output $output, bool $interactive): ?array
    {
        $current = (string) Dotenv::get('DB_CONNECTION', 'sqlite');
        $driver = $this->option($input, 'db', self::DATABASES);

        if ($driver === null && $interactive) {
            $driver = $this->chooseDatabase($output, $current);
        }

        $driver ??= $current;

        if (!in_array($driver, self::DATABASES, true)) {
            throw new \RuntimeException("Unknown database [{$driver}].");
        }

        $env = null;
        $given = $this->givenSettings($input);
        // Choosing a server database is asking for one: create it when it is
        // missing. Without anyone to ask, --create-db has to say so.
        $createAsked = $interactive || $input->hasOption('create-db');

        // Bounded, so input that keeps failing can never loop for ever.
        for ($attempt = 1; $attempt <= 30; $attempt++) {
            if (!extension_loaded('pdo_' . $driver)) {
                $output->error((string) DatabaseHint::for('could not find driver', $driver));

                if (!$interactive) {
                    break;
                }

                [$driver, $env] = [$this->chooseDatabase($output, 'sqlite'), null];

                if (feof($this->input())) {
                    break;
                }

                continue;
            }

            $env ??= ($driver === 'sqlite' ? [] : $given) + $this->settings($driver, $current);
            $config = $this->connection($driver, $env);
            $manager = new DatabaseManager(['default' => $driver, 'connections' => [$driver => $config]]);

            try {
                $manager->connection()->pdo();

                return [$driver, $env, $manager];
            } catch (\Throwable $e) {
                $missing = $driver !== 'sqlite' && DatabaseCreator::isMissing($e->getMessage());
                // About to be created: that is not worth an error.
                if (!($missing && $createAsked)) {
                    $this->explain($output, $driver, $e);
                }

                $failure = $e;
            }

            if ($missing && $createAsked) {
                $createAsked = false;

                if ($this->create($output, $config)) {
                    continue;
                }

                $this->explain($output, $driver, $failure);
            }

            if (!$interactive) {
                if ($missing && !$input->hasOption('create-db')) {
                    $output->writeln(Locale::choose(
                        'Untuk membuatkannya: tambahkan --create-db',
                        'To have it created, add --create-db',
                    ));
                }

                break;
            }

            $action = $this->recover($output, $driver, $env, $missing, $e->getMessage());

            // No more input: never go on by a default.
            if ($action === 'quit' || feof($this->input())) {
                break;
            }

            if ($action === 'create') {
                $this->create($output, $config);
            } elseif ($action === 'rename') {
                $env['DB_DATABASE'] = $this->ask($output, 'DB_DATABASE', $env['DB_DATABASE'] ?? '');
            } elseif ($action === 'credentials') {
                $env = $this->askFor($output, ['DB_HOST', 'DB_PORT', 'DB_USERNAME', 'DB_PASSWORD'], $env);
            } elseif ($action === 'switch') {
                [$driver, $env] = [$this->chooseDatabase($output, 'sqlite'), null];
            }
        }

        $output->writeln(Locale::choose(
            'Tidak ada yang diubah. Lanjutkan nanti dengan: php exora install',
            'Nothing was changed. Continue later with: php exora install',
        ));

        return null;
    }

    private function chooseDatabase(Output $output, string $default): string
    {
        return $this->choose($output, 'Database', [
            'sqlite' => Locale::choose('SQLite: satu file, langsung jalan', 'SQLite: a single file, works right away'),
            'mysql' => 'MySQL / MariaDB',
            'pgsql' => 'PostgreSQL',
        ], in_array($default, self::DATABASES, true) ? $default : 'sqlite');
    }

    /**
     * Advice first, the server's own words under it.
     */
    private function explain(Output $output, string $driver, \Throwable $e): void
    {
        $reason = ($e->getPrevious() ?? $e)->getMessage();
        $hint = DatabaseHint::for($reason, $driver);

        $output->newLine();
        $output->error($hint ?? $reason);

        if ($hint !== null) {
            $output->writeln('  ' . $reason);
        }
    }

    /**
     * What to do about a connection that failed.
     *
     * @param array<string, string> $env
     */
    private function recover(Output $output, string $driver, array $env, bool $missing, string $reason): string
    {
        $name = $env['DB_DATABASE'] ?? '';
        $choices = [];

        if ($missing && DatabaseCreator::isSafeName($name)) {
            $choices['create'] = Locale::choose("Buat database \"{$name}\" (disarankan)", "Create the database \"{$name}\" (recommended)");
        }

        $choices['retry'] = Locale::choose('Coba lagi', 'Try again');

        if ($driver !== 'sqlite') {
            $choices['rename'] = Locale::choose('Ganti nama database', 'Change the database name');
            $choices['credentials'] = Locale::choose('Ubah host, port, user, atau password', 'Change host, port, user, or password');
        }

        $choices['switch'] = Locale::choose('Ganti jenis database (mis. SQLite)', 'Choose another database (such as SQLite)');
        $choices['quit'] = Locale::choose('Keluar, lanjutkan nanti', 'Quit and continue later');

        $default = match (true) {
            isset($choices['create']) => 'create',
            isset($choices['credentials']) && (str_contains($reason, '[1045]') || str_contains($reason, 'password')) => 'credentials',
            default => 'retry',
        };

        return $this->choose($output, Locale::choose('Apa yang dilakukan?', 'What now?'), $choices, $default);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function create(Output $output, array $config): bool
    {
        try {
            DatabaseCreator::create($config);
        } catch (\Throwable $e) {
            $output->error(($e->getPrevious() ?? $e)->getMessage());
            $output->writeln(Locale::choose(
                'Database tidak bisa dibuat. Mungkin user ini tidak diizinkan.',
                'The database could not be created. This user may not be allowed to.',
            ));

            return false;
        }

        $name = (string) $config['database'];
        $output->success(Locale::choose("Database \"{$name}\" dibuat.", "Created the database \"{$name}\"."));

        return true;
    }

    /**
     * --db-host and its like. There is no option for the password: it would
     * stay in the terminal's history.
     *
     * @return array<string, string>
     */
    private function givenSettings(Input $input): array
    {
        $given = [];

        foreach (['db-host' => 'DB_HOST', 'db-port' => 'DB_PORT', 'db-name' => 'DB_DATABASE', 'db-user' => 'DB_USERNAME'] as $option => $key) {
            $value = $input->option($option);

            if (is_string($value) && $value !== '') {
                $given[$key] = $value;
            }
        }

        return $given;
    }

    /**
     * The values in .env, or the usual ones for this kind of database.
     *
     * @return array<string, string> the .env lines for this database
     */
    private function settings(string $driver, string $current): array
    {
        if ($driver === 'sqlite') {
            // A DB_DATABASE left from a server database is not a file name.
            return ['DB_CONNECTION' => 'sqlite'] + ($current === 'sqlite' ? [] : ['DB_DATABASE' => '']);
        }

        $same = $current === $driver;
        $defaults = [
            'DB_HOST' => '127.0.0.1',
            'DB_PORT' => self::PORTS[$driver],
            'DB_DATABASE' => $this->databaseName(),
            'DB_USERNAME' => $driver === 'mysql' ? 'root' : 'postgres',
            'DB_PASSWORD' => '',
        ];
        $env = ['DB_CONNECTION' => $driver];

        foreach ($defaults as $key => $default) {
            // Values meant for another kind of server are not offered again.
            $value = (string) Dotenv::get($key, '');
            $env[$key] = $value !== '' && ($same || $current === 'sqlite') ? $value : $default;
        }

        return $env;
    }

    /**
     * @param list<string>          $keys
     * @param array<string, string> $env
     *
     * @return array<string, string>
     */
    private function askFor(Output $output, array $keys, array $env): array
    {
        foreach ($keys as $key) {
            $env[$key] = $key === 'DB_PASSWORD'
                ? $this->secret($output, $key, $env[$key] ?? '')
                : $this->ask($output, $key, $env[$key] ?? '');
        }

        return $env;
    }

    /**
     * @param array<string, string> $env
     *
     * @return array<string, mixed> connection config
     */
    private function connection(string $driver, array $env): array
    {
        if ($driver === 'sqlite') {
            $file = (string) ($env['DB_DATABASE'] ?? Dotenv::get('DB_DATABASE', ''));
            $path = $file !== '' ? $file : $this->app()->basePath('storage' . DIRECTORY_SEPARATOR . 'database.sqlite');

            if (!is_file($path) && $path !== ':memory:') {
                @touch($path);
            }

            return ['driver' => 'sqlite', 'database' => $path];
        }

        return [
            'driver' => $driver,
            'host' => $env['DB_HOST'],
            'port' => $env['DB_PORT'],
            'database' => $env['DB_DATABASE'],
            'username' => $env['DB_USERNAME'],
            'password' => $env['DB_PASSWORD'],
        ] + ($driver === 'mysql' ? ['charset' => 'utf8mb4'] : []);
    }

    /**
     * --migrate and --no-migrate answer; without anyone to ask, migrate. A
     * server database that already holds tables is not touched unasked.
     */
    private function wantsMigration(Input $input, Output $output, bool $interactive, bool $firstSetup, DatabaseManager $manager, string $driver): bool
    {
        if ($input->hasOption('no-migrate')) {
            return false;
        }

        if (!$interactive) {
            return true;
        }

        if ($firstSetup && $driver !== 'sqlite' && $this->holdsTables($manager, $driver)) {
            $output->comment(Locale::choose(
                'Database ini sudah berisi tabel. Pastikan memang untuk proyek ini.',
                'This database already holds tables. Make sure it is meant for this project.',
            ));

            return $this->confirm($output, Locale::choose('Tetap jalankan migrate?', 'Run the migrations anyway?'), false);
        }

        return $input->hasOption('migrate')
            || $this->confirm($output, Locale::choose('Jalankan migrate sekarang?', 'Run the migrations now?'), true);
    }

    private function holdsTables(DatabaseManager $manager, string $driver): bool
    {
        $schema = $driver === 'mysql' ? 'database()' : 'current_schema()';
        $statement = $manager->connection()->pdo()->query("select count(*) from information_schema.tables where table_schema = {$schema}");

        return $statement !== false && (int) $statement->fetchColumn() > 0;
    }

    /**
     * The application may have started before there was an .env, and would
     * then still think it runs in production.
     */
    private function readEnvironment(): void
    {
        $config = $this->app()->make('config');

        if ($config instanceof Repository) {
            $config->set('app.env', (string) Dotenv::get('APP_ENV', 'production'));
        }
    }

    private function migrate(Output $output, DatabaseManager $manager, bool $run): void
    {
        // Migrations use the Schema facade, so it must point at the new database.
        DB::setManager($manager);
        Schema::setManager($manager);
        Model::setConnectionResolver($manager);
        $this->app()->instance(DatabaseManager::class, $manager);

        if (!$run) {
            return;
        }

        $output->newLine();
        $output->writeln('  ' . Locale::choose('Menjalankan migrate', 'Running the migrations'));
        (new Migrator($manager->connection(), $this->app()->basePath('database' . DIRECTORY_SEPARATOR . 'migrations')))
            ->run(static fn (string $name, float $seconds) => $output->task($name, $seconds));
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
        // Windows: PowerShell reads without echo; typed in plain sight if it cannot.
        if (PHP_OS_FAMILY === 'Windows' && $this->stdin === null && $this->isTerminal()) {
            fwrite($output->getStream(), $question . ($default !== '' ? ' [' . Locale::choose('tetap', 'keep') . ']' : '') . ': ');
            $read = 'powershell -NoProfile -Command "$s = Read-Host -AsSecureString; [Net.NetworkCredential]::new(\'\', $s).Password"';
            $process = proc_open($read, [0 => STDIN, 1 => ['pipe', 'w'], 2 => STDERR], $pipes);

            if (is_resource($process)) {
                $answer = rtrim((string) stream_get_contents($pipes[1]), "\r\n");
                fclose($pipes[1]);

                if (proc_close($process) === 0) {
                    return $answer === '' ? $default : $answer;
                }
            }
        }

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
