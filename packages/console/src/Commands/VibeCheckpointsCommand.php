<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Console\Support\Checkpoints;
use Exora\Core\Support\Locale;

class VibeCheckpointsCommand extends VibeCommand
{
    protected string $name = 'vibe:checkpoints';

    protected string $description = 'List the saved checkpoints';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        $this->localFromEnv();
        $rows = [];

        foreach ((new Checkpoints($this->app()->basePath()))->all() as $checkpoint) {
            $rows[] = [$checkpoint['id'], date('Y-m-d H:i:s', (int) $checkpoint['at']), $checkpoint['label'], count($checkpoint['files'])];
        }

        if ($rows === []) {
            $output->info(Locale::choose('Belum ada checkpoint.', 'No checkpoints yet.'));

            return 0;
        }

        $output->table(['ID', Locale::choose('Waktu', 'Time'), 'Label', 'File'], $rows);

        return 0;
    }
}
