<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Support\Locale;
use Exora\Core\Support\Maintenance;

class UpCommand extends Command
{
    protected string $name = 'up';

    protected string $description = 'End maintenance';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        $maintenance = new Maintenance(app()->basePath());

        if (!$maintenance->active()) {
            $output->writeln(Locale::choose('Aplikasi tidak sedang dalam perbaikan.', 'The application is not down.'));

            return 0;
        }

        if (!$maintenance->stop()) {
            $output->error(Locale::choose('Tidak bisa menghapus ', 'Could not delete ') . $maintenance->path());

            return 1;
        }

        $output->success(Locale::choose('Aplikasi aktif lagi.', 'The application is up again.'));

        return 0;
    }
}
