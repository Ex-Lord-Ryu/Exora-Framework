<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Support\Locale;
use Exora\Core\Support\Maintenance;

class DownCommand extends Command
{
    protected string $name = 'down';

    protected string $description = 'Show the maintenance page (--secret=, --retry=seconds)';

    protected ?array $accepts = ['secret', 'retry'];

    public function handle(Input $input, Output $output): int
    {
        $secret = $input->option('secret');

        if ($secret !== null && (!is_string($secret) || preg_match('/^[A-Za-z0-9_-]{8,100}$/', $secret) !== 1)) {
            $output->error(Locale::choose(
                '--secret minimal 8 huruf, angka, "-" atau "_".',
                '--secret needs at least 8 letters, numbers, "-" or "_".',
            ));

            return 1;
        }

        $secret ??= bin2hex(random_bytes(16));
        (new Maintenance(app()->basePath()))->start($secret, max(0, (int) $input->option('retry', 60)));

        $url = rtrim((string) app()->config('app.url', ''), '/') . '/' . $secret;

        $output->success(Locale::choose('Aplikasi dalam perbaikan.', 'The application is down for maintenance.'));
        $output->writeln(Locale::choose('Jalan masuk Anda: ', 'Your way in: ') . $url);
        $output->writeln(Locale::choose('Selesai: php exora up', 'When done: php exora up'));

        return 0;
    }
}
