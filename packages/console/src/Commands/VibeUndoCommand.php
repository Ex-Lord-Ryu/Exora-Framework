<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Console\Support\Checkpoints;
use Exora\Core\Support\Locale;

/**
 * Puts the project files back to a checkpoint. Files only: the database stays.
 */
class VibeUndoCommand extends VibeCommand
{
    protected string $name = 'vibe:undo';

    protected string $description = 'Put the files back to the last checkpoint ([id] --force); not the database';

    protected ?array $accepts = ['force'];

    /**
     * @param resource|null $stdin
     * @param bool|null     $interactive null: ask only when stdin is a terminal
     */
    public function __construct(private $stdin = null, private readonly ?bool $interactive = null)
    {
    }

    public function handle(Input $input, Output $output): int
    {
        if (!$this->localFromEnv()) {
            $output->error(Locale::choose('vibe:undo hanya untuk APP_ENV=local.', 'vibe:undo is for APP_ENV=local only.'));

            return 1;
        }

        try {
            return $this->undo($input, $output, new Checkpoints($this->app()->basePath()));
        } catch (\RuntimeException $e) {
            $output->error($e->getMessage());

            return 1;
        }
    }

    private function undo(Input $input, Output $output, Checkpoints $checkpoints): int
    {
        $id = $input->argument(0);

        if (!is_string($id)) {
            // Not the copies vibe:undo itself made: those are for coming back.
            foreach ($checkpoints->all() as $checkpoint) {
                if (!$checkpoint['safety']) {
                    $id = $checkpoint['id'];

                    break;
                }
            }
        }

        if (!is_string($id)) {
            $output->error(Locale::choose(
                'Belum ada checkpoint. Buat sebelum mengubah: php exora vibe:checkpoint',
                'No checkpoint yet. Make one before changing things: php exora vibe:checkpoint',
            ));

            return 1;
        }

        $label = $checkpoints->find($id)['label'];
        $diff = $checkpoints->diff($id);

        if (array_filter($diff) === []) {
            $output->info(Locale::choose(
                "Tidak ada yang berubah sejak checkpoint {$id}. Yang lebih lama: php exora vibe:checkpoints",
                "Nothing changed since checkpoint {$id}. For an older one: php exora vibe:checkpoints",
            ));

            return 0;
        }

        $output->writeln(trim("Checkpoint {$id} {$label}"));

        foreach ([
            'changed' => Locale::choose('dikembalikan', 'restore'),
            'missing' => Locale::choose('dibuat lagi', 'bring back'),
            'added' => Locale::choose('DIHAPUS', 'DELETE'),
        ] as $kind => $verb) {
            foreach ($diff[$kind] as $path) {
                $output->writeln("  {$verb}: {$path}");
            }
        }

        if (preg_grep('#^database/migrations/#', array_merge(...array_values($diff))) !== []) {
            $output->comment(Locale::choose(
                'Ada migrasi di daftar ini. Database tidak ikut kembali: bila sudah dijalankan, jalankan migrate:rollback dulu.',
                'Migrations are in this list. The database is not restored: if they ran, do migrate:rollback first.',
            ));
        }

        if (!$input->hasOption('force') && !$this->confirmed($input, $output)) {
            $output->info(Locale::choose('Tidak ada yang diubah. (Tanpa bertanya: --force)', 'Nothing was changed. (Without asking: --force)'));

            return 1;
        }

        $back = $checkpoints->restore($id);
        $output->success(Locale::choose(
            "File dikembalikan. Batalkan dengan: php exora vibe:undo {$back}",
            "Files restored. To reverse this: php exora vibe:undo {$back}",
        ));

        return 0;
    }

    private function confirmed(Input $input, Output $output): bool
    {
        $stdin = $this->stdin ?? (defined('STDIN') ? STDIN : null);

        if ($input->hasOption('no-interaction') || $stdin === null || !($this->interactive ?? stream_isatty($stdin))) {
            return false;
        }

        $output->write(Locale::choose('Lanjutkan? (y/t) [t]: ', 'Continue? (y/n) [n]: '));

        return strtolower(trim((string) fgets($stdin))) === 'y';
    }
}
