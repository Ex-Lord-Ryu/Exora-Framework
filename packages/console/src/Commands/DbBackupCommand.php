<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Support\Locale;
use Exora\Database\Backup;

class DbBackupCommand extends DatabaseCommand
{
    protected string $name = 'db:backup';

    protected string $description = 'Copy the database to storage/backups (--path=, --keep=N, --binary=)';

    protected ?array $accepts = ['binary', 'path', 'keep'];

    public function handle(Input $input, Output $output): int
    {
        $connection = $this->manager()->connection();
        $binary = $input->option('binary');
        $backup = new Backup($connection, is_string($binary) ? $binary : null);
        $folder = $this->app()->basePath('storage' . DIRECTORY_SEPARATOR . 'backups');
        $path = $input->option('path');
        $file = is_string($path) && $path !== ''
            ? $path
            : $folder . DIRECTORY_SEPARATOR . $connection->getDriverName() . '-' . date('Ymd-His') . '.' . $backup->extension();

        // Never committed, also in projects whose .gitignore does not know the folder.
        if ($file !== $path && !is_file($folder . DIRECTORY_SEPARATOR . '.gitignore')) {
            if (!is_dir($folder)) {
                mkdir($folder, 0700, true);
            }

            file_put_contents($folder . DIRECTORY_SEPARATOR . '.gitignore', "*\n");
        }

        $backup->to($file);
        $output->success(Locale::choose("Cadangan dibuat: {$file}", "Backup written: {$file}"));

        $keep = (int) $input->option('keep', 0);

        if ($keep > 0 && $file !== $path) {
            $this->prune($folder, $connection->getDriverName(), $backup->extension(), $keep);
        }

        return 0;
    }

    /**
     * Only files this command names itself are ever deleted.
     */
    private function prune(string $folder, string $driver, string $extension, int $keep): void
    {
        $files = preg_grep(
            '/[\\\\\/]' . $driver . '-\d{8}-\d{6}\.' . $extension . '$/',
            glob($folder . DIRECTORY_SEPARATOR . '*') ?: [],
        ) ?: [];
        rsort($files);

        foreach (array_slice($files, $keep) as $old) {
            unlink($old);
        }
    }
}
