<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Support\Locale;
use Exora\Database\DatabaseHint;
use Exora\Database\Migrations\Migrator;
use Exora\Redis\Client;

/**
 * Look for the usual reasons a project does not run, and say how to fix them.
 */
class DoctorCommand extends DatabaseCommand
{
    protected string $name = 'doctor';

    protected string $description = 'Check PHP, settings, folders, and the database';

    protected ?array $accepts = [];

    private int $failures = 0;

    public function handle(Input $input, Output $output): int
    {
        $this->failures = 0;
        $app = $this->app();
        $driver = (string) $app->config('database.default', 'sqlite');

        $this->check($output, 'PHP ' . PHP_VERSION, version_compare(PHP_VERSION, '8.3.0', '>='), Locale::choose('Butuh PHP 8.3 atau lebih baru.', 'PHP 8.3 or newer is needed.'));

        foreach (['pdo', 'pdo_' . $driver, 'mbstring', 'openssl', 'sodium', 'fileinfo', 'curl', 'json'] as $extension) {
            $this->check($output, "ext-{$extension}", extension_loaded($extension), Locale::choose('Aktifkan di php.ini (letaknya: php --ini).', 'Enable it in php.ini (find it with: php --ini).'));
        }

        if (!extension_loaded('zip')) {
            $this->warn($output, 'ext-zip', Locale::choose('Hanya perlu untuk Excel (.xlsx).', 'Only needed for Excel (.xlsx) files.'));
        }

        $this->check($output, '.env', is_file($app->environmentPath()), Locale::choose('Jalankan: php exora install', 'Run: php exora install'));
        $this->check($output, 'APP_KEY', (string) $app->config('app.key', '') !== '', Locale::choose('Jalankan: php exora key:generate', 'Run: php exora key:generate'));

        foreach (['storage', 'storage/logs', 'storage/sessions', 'storage/views'] as $folder) {
            $path = $app->basePath($folder);
            $this->check($output, $folder, is_dir($path) && is_writable($path), Locale::choose('Buat foldernya dan beri izin tulis.', 'Create the folder and make it writable.'));
        }

        if (!is_file($app->basePath('public/.htaccess'))) {
            $this->warn($output, 'public/.htaccess', Locale::choose(
                'Tanpa ini Apache hanya membuka halaman depan. Lihat panduan 16-install. Nginx tidak memerlukannya.',
                'Without it Apache only opens the home page. See the 16-install guide. Nginx does not need it.',
            ));
        }

        $this->database($output, $driver);
        $this->redis($output);

        if ($app->config('app.env') === 'production' && (bool) $app->config('app.debug')) {
            $this->check($output, 'APP_DEBUG', false, Locale::choose('Matikan di produksi: APP_DEBUG=false', 'Turn it off in production: APP_DEBUG=false'));
        }

        $currency = \Exora\Core\Support\Currency::current();

        if (!isset(\Exora\Core\Support\Currency::all()[$currency])) {
            $this->warn($output, 'APP_CURRENCY', Locale::choose("{$currency} bukan kode ISO 4217.", "{$currency} is not an ISO 4217 code."));
        }

        if (!extension_loaded('gd')) {
            $this->warn($output, 'ext-gd', Locale::choose('Tanpa ini foto yang diunggah tidak diperkecil.', 'Without it uploaded pictures are not shrunk.'));
        }

        $upload = $this->bytes((string) ini_get('upload_max_filesize'));

        if ($upload > 0 && $upload < 2 * 1024 * 1024) {
            $this->warn($output, 'upload_max_filesize', Locale::choose('Kurang dari 2 MB; unggah foto profil bisa gagal.', 'Below 2 MB; uploading a profile photo may fail.'));
        }

        $output->newLine();

        if ($this->failures > 0) {
            $output->writeln(Locale::choose("Ada {$this->failures} masalah.", "{$this->failures} problem(s) found."));

            return 1;
        }

        $output->writeln(Locale::choose('Semua baik.', 'Everything looks fine.'));

        return 0;
    }

    private function database(Output $output, string $driver): void
    {
        try {
            $connection = $this->manager()->connection();
            $connection->pdo();

            $migrator = new Migrator($connection, $this->app()->basePath('database' . DIRECTORY_SEPARATOR . 'migrations'));
            $this->check($output, "database ({$driver})", true);

            $pending = 0;

            foreach ($migrator->status() as $migration) {
                $pending += $migration['ran'] ? 0 : 1;
            }

            $this->check($output, 'migrations', $pending === 0, Locale::choose("{$pending} belum dijalankan: php exora migrate", "{$pending} pending: php exora migrate"));
        } catch (\Throwable $e) {
            $this->check($output, "database ({$driver})", false, DatabaseHint::for($e->getMessage(), $driver) ?? $e->getMessage());
        }
    }

    /**
     * Only when something is set to use it.
     */
    private function redis(Output $output): void
    {
        $app = $this->app();

        if (!in_array('redis', [$app->config('cache.default'), $app->config('session.driver'), $app->config('queue.default')], true)) {
            return;
        }

        try {
            $redis = $app->make(Client::class);

            if (!$redis instanceof Client) {
                throw new \RuntimeException('RedisServiceProvider is not registered.');
            }

            $redis->command('PING');
            $this->check($output, 'redis', true);
        } catch (\Throwable $e) {
            $this->check($output, 'redis', false, $e->getMessage());
        }
    }

    private function check(Output $output, string $name, bool $passed, string $advice = ''): void
    {
        $output->writeln(($passed ? '[ok]    ' : '[GAGAL] ') . $name . ($passed ? '' : ' — ' . $advice));
        $this->failures += $passed ? 0 : 1;
    }

    private function warn(Output $output, string $name, string $advice): void
    {
        $output->writeln('[!]     ' . $name . ' — ' . $advice);
    }

    private function bytes(string $value): int
    {
        $number = (int) $value;

        return match (strtoupper(substr(trim($value), -1))) {
            'G' => $number * 1024 ** 3,
            'M' => $number * 1024 ** 2,
            'K' => $number * 1024,
            default => $number,
        };
    }
}
