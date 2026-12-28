<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Support\Locale;

class VibeStatusCommand extends VibeCommand
{
    protected string $name = 'vibe:status';

    protected string $description = 'Whether the project is prepared for AI assistants';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        $vibe = $this->vibe();

        if (!$vibe->enabled()) {
            $output->writeln(Locale::choose('Vibe: mati. Nyalakan dengan: php exora vibe:enable', 'Vibe: off. Turn it on with: php exora vibe:enable'));
        } elseif ($vibe->outdated()) {
            $output->writeln(Locale::choose(
                'Vibe: aktif, tetapi panduannya usang. Jalankan lagi: php exora vibe:enable',
                'Vibe: on, but the guide is out of date. Run again: php exora vibe:enable',
            ));
        } else {
            $output->writeln(Locale::choose('Vibe: aktif, panduan sesuai versi terpasang.', 'Vibe: on, the guide matches the installed version.'));
        }

        if (!$this->local()) {
            $output->writeln(Locale::choose('APP_ENV bukan local: alat vibe tidak dijalankan di sini.', 'APP_ENV is not local: vibe tools do not run here.'));
        }

        return 0;
    }
}
