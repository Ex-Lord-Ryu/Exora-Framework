<?php

declare(strict_types=1);

namespace Exora\Console\Support;

/**
 * The few git steps a new project needs. Arguments are passed as a list, never
 * through a shell.
 */
class Git
{
    /**
     * git is installed and the folder is not already in a repository.
     */
    public static function canStart(string $path): bool
    {
        return !file_exists($path . DIRECTORY_SEPARATOR . '.git')
            && self::run($path, '--version') === 0
            && self::run($path, 'rev-parse', '--is-inside-work-tree') !== 0;
    }

    public static function init(string $path): bool
    {
        return self::run($path, 'init', '-q') === 0;
    }

    /**
     * False when git refuses, usually because no name and email are set.
     */
    public static function commit(string $path, string $message): bool
    {
        return self::run($path, 'add', '-A') === 0 && self::run($path, 'commit', '-q', '-m', $message) === 0;
    }

    private static function run(string $path, string ...$arguments): int
    {
        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $process = @proc_open(
            ['git', ...array_values($arguments)],
            [0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']],
            $pipes,
            $path,
        );

        return is_resource($process) ? proc_close($process) : 1;
    }
}
