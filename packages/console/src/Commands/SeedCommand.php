<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Support\Locale;
use Exora\Database\Seeder;

class SeedCommand extends DatabaseCommand
{
    protected string $name = 'db:seed';

    protected string $description = 'Run database/seeders/DatabaseSeeder.php';

    protected ?array $accepts = ['force'];

    public function handle(Input $input, Output $output): int
    {
        if (\Exora\Core\Application::getInstance()?->isProduction() && !$input->hasOption('force')) {
            $output->error('Seeding changes production data. Add --force if that is what you want.');

            return 1;
        }

        $class = 'Database\\Seeders\\DatabaseSeeder';

        if (!class_exists($class)) {
            $output->error(Locale::choose(
                'database/seeders/DatabaseSeeder.php tidak ada.',
                'database/seeders/DatabaseSeeder.php does not exist.',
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
}
