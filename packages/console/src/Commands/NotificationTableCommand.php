<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Console\Support\FileWriter;
use Exora\Console\Support\Stub;
use Exora\Console\Support\Stubs;
use Exora\Core\Support\Locale;

class NotificationTableCommand extends Command
{
    protected string $name = 'notification:table';

    protected string $description = 'Create the migration of the notifications table';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        $folder = app()->basePath('database/migrations');

        if ((glob($folder . '/*_create_notifications_table.php') ?: []) !== []) {
            $output->writeln(Locale::choose('Migration-nya sudah ada.', 'The migration is already there.'));

            return 0;
        }

        $file = $folder . '/' . date('Y_m_d_His') . '_create_notifications_table.php';
        FileWriter::write($file, Stub::render(Stubs::get('notifications.table'), []));
        $output->success(Locale::choose('Dibuat. Jalankan: php exora migrate', 'Created. Run: php exora migrate'));

        return 0;
    }
}
