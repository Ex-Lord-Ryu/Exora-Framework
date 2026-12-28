<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Console\Support\Checkpoints;
use Exora\Core\Support\Locale;

class VibeCheckpointCommand extends VibeCommand
{
    protected string $name = 'vibe:checkpoint';

    protected string $description = 'Save the project files, to go back to with vibe:undo ("label")';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        if (!$this->localFromEnv()) {
            $output->error(Locale::choose('Checkpoint hanya untuk APP_ENV=local.', 'Checkpoints are for APP_ENV=local only.'));

            return 1;
        }

        try {
            $checkpoint = (new Checkpoints($this->app()->basePath()))->create(implode(' ', array_map('strval', $input->arguments())));
        } catch (\RuntimeException $e) {
            $output->error($e->getMessage());

            return 1;
        }

        $count = count($checkpoint['files']);
        $output->success(Locale::choose(
            "Checkpoint {$checkpoint['id']} disimpan ({$count} file). Kembali: php exora vibe:undo",
            "Checkpoint {$checkpoint['id']} saved ({$count} files). Go back with: php exora vibe:undo",
        ));

        foreach ($checkpoint['skipped'] as $path) {
            $output->comment(Locale::choose("Terlalu besar, tidak disalin: {$path}", "Too large, not copied: {$path}"));
        }

        return 0;
    }
}
