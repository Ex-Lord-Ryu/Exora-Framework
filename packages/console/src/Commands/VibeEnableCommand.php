<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Support\Locale;

class VibeEnableCommand extends VibeCommand
{
    protected string $name = 'vibe:enable';

    protected string $description = 'Prepare the project for AI coding assistants (local only)';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        if (!$this->local()) {
            $output->error(Locale::choose('Hanya bisa dipakai saat APP_ENV=local.', 'Only available when APP_ENV=local.'));

            return 1;
        }

        $vibe = $this->vibe();
        $vibe->enable();

        if (!$vibe->mcp(true)) {
            $output->error(Locale::choose(
                '.mcp.json tidak bisa dibaca, jadi tidak diubah. Perbaiki lalu jalankan lagi.',
                '.mcp.json could not be read, so it was not changed. Fix it and run this again.',
            ));
        }

        $output->success(Locale::choose(
            'Siap untuk asisten AI. Ditulis: AGENTS.md, docs/06-ai/exora-guide.md, dan .mcp.json. Commit ketiganya.',
            'Ready for AI assistants. Written: AGENTS.md, docs/06-ai/exora-guide.md, and .mcp.json. Commit all three.',
        ));

        // Claude Code reads AGENTS.md only when there is no CLAUDE.md.
        $claude = $this->app()->basePath('CLAUDE.md');

        if (is_file($claude) && !str_contains((string) file_get_contents($claude), '@AGENTS.md')) {
            $output->writeln(Locale::choose(
                'Proyek ini punya CLAUDE.md: tambahkan baris "@AGENTS.md" di dalamnya agar ikut dibaca.',
                'This project has a CLAUDE.md: add a line "@AGENTS.md" to it so both are read.',
            ));
        }

        return 0;
    }
}
