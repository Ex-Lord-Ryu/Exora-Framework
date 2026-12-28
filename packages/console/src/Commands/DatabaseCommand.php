<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Application;
use Exora\Core\Support\Locale;
use Exora\Database\DatabaseManager;
use Exora\Database\Migrations\Migrator;
use Exora\Database\Seeder;

abstract class DatabaseCommand extends Command
{
    protected function app(): Application
    {
        $app = Application::getInstance();

        if ($app === null) {
            throw new \RuntimeException('Application has not been bootstrapped.');
        }

        return $app;
    }

    protected function migrator(): Migrator
    {
        return new Migrator(
            $this->manager()->connection(),
            $this->app()->basePath('database' . DIRECTORY_SEPARATOR . 'migrations'),
        );
    }

    /**
     * True, with the reason said, when this would change production data and
     * --force was not given.
     */
    protected function refused(Input $input, Output $output, string $what): bool
    {
        if (!$this->app()->isProduction() || $input->hasOption('force')) {
            return false;
        }

        $output->error("{$what} changes production data. Add --force if that is what you want.");

        return true;
    }

    protected function runMigrations(Output $output): void
    {
        $ran = $this->migrator()->run(static fn (string $name, float $seconds) => $output->task($name, $seconds));

        if ($ran === []) {
            $output->info('Nothing to migrate.');
        } else {
            $output->success(count($ran) . ' migration(s) ran.');
        }
    }

    /**
     * DatabaseSeeder, or the one named: "ProductSeeder" or a full class name.
     *
     * @return int the exit code
     */
    protected function seed(Output $output, mixed $name = null): int
    {
        $name = is_string($name) && $name !== '' ? str_replace('/', '\\', $name) : 'DatabaseSeeder';
        $class = str_contains($name, '\\') ? $name : 'Database\\Seeders\\' . $name;

        if (!class_exists($class)) {
            $output->error(Locale::choose(
                "Seeder {$class} tidak ada di database/seeders.",
                "Seeder {$class} does not exist in database/seeders.",
            ));

            return 1;
        }

        $seeder = new $class();

        if (!$seeder instanceof Seeder) {
            $output->error("[{$class}] must extend " . Seeder::class . '.');

            return 1;
        }

        $started = microtime(true);
        $seeder->run();
        $output->task(Locale::choose('Data awal diisi', 'Database seeded'), microtime(true) - $started);

        return 0;
    }

    protected function manager(): DatabaseManager
    {
        $manager = $this->app()->make(DatabaseManager::class);

        if (!$manager instanceof DatabaseManager) {
            throw new \RuntimeException('DatabaseManager is not available. Register DatabaseServiceProvider.');
        }

        return $manager;
    }
}
