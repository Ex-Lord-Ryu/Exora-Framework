<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Application;
use Exora\Core\Support\Locale;

/**
 * Serve storage/app/public at /storage. Private files (storage/app/private)
 * are never linked.
 */
class StorageLinkCommand extends Command
{
    protected string $name = 'storage:link';

    protected string $description = 'Make storage/app/public reachable at /storage';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        $app = Application::getInstance() ?? throw new \RuntimeException('Application has not been bootstrapped.');
        $target = $app->basePath('storage' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'public');
        $link = $app->basePath('public' . DIRECTORY_SEPARATOR . 'storage');

        if (file_exists($link) || is_link($link)) {
            if ($this->isSameDirectory($link, $target)) {
                $output->info(Locale::choose('public/storage sudah tersambung.', 'public/storage is already linked.'));

                return 0;
            }

            $output->error(Locale::choose(
                'public/storage sudah ada dan bukan tautan ke storage/app/public. Pindahkan dulu.',
                'public/storage exists and does not point to storage/app/public. Move it first.',
            ));

            return 1;
        }

        if (!is_dir($target) && !@mkdir($target, 0775, true) && !is_dir($target)) {
            $output->error("Unable to create [{$target}].");

            return 1;
        }

        if (!$this->link($target, $link)) {
            $output->error(Locale::choose('Gagal membuat tautan public/storage.', 'Could not create the public/storage link.'));

            return 1;
        }

        $output->success(Locale::choose(
            'public/storage tersambung ke storage/app/public.',
            'public/storage now points to storage/app/public.',
        ));

        return 0;
    }

    /**
     * The same directory on disk. Windows can spell one path in several ways
     * (short names, letter case), so the text alone is not enough.
     */
    private function isSameDirectory(string $link, string $target): bool
    {
        clearstatcache(true);

        if (realpath($link) !== false && realpath($link) === realpath($target)) {
            return true;
        }

        $first = @stat($link);
        $second = @stat($target);

        return $first !== false && $second !== false && $first['ino'] !== 0
            && $first['ino'] === $second['ino'] && $first['dev'] === $second['dev'];
    }

    private function link(string $target, string $link): bool
    {
        if (@symlink($target, $link)) {
            return true;
        }

        if (PHP_OS_FAMILY !== 'Windows') {
            return false;
        }

        // A junction needs no administrator rights, unlike a Windows symlink.
        // cmd expands %VAR% even inside quotes, so such paths are refused.
        if (str_contains($target . $link, '%') || str_contains($target . $link, '"')) {
            return false;
        }

        exec('mklink /J "' . $link . '" "' . $target . '"', $lines, $code);

        return $code === 0;
    }
}
