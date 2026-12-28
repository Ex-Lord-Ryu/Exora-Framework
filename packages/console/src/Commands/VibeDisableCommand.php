<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Support\Locale;

class VibeDisableCommand extends VibeCommand
{
    protected string $name = 'vibe:disable';

    protected string $description = 'Remove what vibe:enable added';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        $this->vibe()->disable();
        $output->success(Locale::choose('Bagian untuk asisten AI sudah dihapus.', 'The part for AI assistants is removed.'));

        return 0;
    }
}
