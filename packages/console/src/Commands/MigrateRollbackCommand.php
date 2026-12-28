<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Database\Migrations\Migrator;

class MigrateRollbackCommand extends DatabaseCommand
{
    protected string $name = 'migrate:rollback';

    protected string $description = 'Roll back the last database migration batch';

    protected ?array $accepts = ['step', 'force'];

    public function handle(Input $input, Output $output): int
    {
        if (\Exora\Core\Application::getInstance()?->isProduction() && !$input->hasOption('force')) {
            $output->error('Rolling back changes production data. Add --force if that is what you want.');

            return 1;
        }

        $steps = $input->option('step');
        $steps = is_string($steps) ? (int) $steps : null;

        $rolledBack = $this->migrator()->rollback($steps, static fn (string $name, float $seconds) => $output->task($name, $seconds));

        if ($rolledBack === []) {
            $output->info('Nothing to rollback.');

            return 0;
        }

        $output->success(count($rolledBack) . ' migration(s) rolled back.');

        return 0;
    }

    protected function migrator(): Migrator
    {
        return new Migrator(
            $this->manager()->connection(),
            $this->app()->basePath('database' . DIRECTORY_SEPARATOR . 'migrations'),
        );
    }
}
