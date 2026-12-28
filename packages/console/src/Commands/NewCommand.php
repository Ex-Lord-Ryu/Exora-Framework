<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Application;
use Exora\Core\Crypto\Encrypter;
use RuntimeException;

/**
 * Create a new Exora application.
 *
 *   php exora new my-app         released skeleton
 *   php exora new my-app --dev   wired to this framework checkout
 *
 * A checkout copies its own skeleton/. An installed package does not ship it
 * (export-ignore), so it runs "composer create-project" instead.
 */
class NewCommand extends Command
{
    protected string $name = 'new';

    protected string $description = 'Create a new Exora application (--dev: use this framework checkout)';

    protected ?array $accepts = ['dev'];

    public function handle(Input $input, Output $output): int
    {
        $name = $input->argument(0);

        if (!is_string($name) || trim($name) === '') {
            $output->error('Usage: php exora new <directory> [--dev]');

            return 1;
        }

        $target = str_starts_with($name, '/') || preg_match('/^[A-Za-z]:[\\\\\\/]/', $name) === 1
            ? rtrim($name, '/\\')
            : getcwd() . DIRECTORY_SEPARATOR . trim($name, '/\\');

        $skeleton = $this->skeletonPath();
        $dev = $input->hasOption('dev');

        if (is_dir($target) && count(scandir($target) ?: []) > 2) {
            $output->error("Target directory is not empty: {$target}");

            return 1;
        }

        if (!is_dir($skeleton)) {
            if ($dev) {
                $output->error('--dev needs a framework checkout with a skeleton/ directory.');

                return 1;
            }

            return $this->createProject($target, $output);
        }

        try {
            $this->copyDirectory($skeleton, $target);
            $this->writeEnv($target);

            if ($dev) {
                $this->writeComposerRepositories($target);
            }
        } catch (\Throwable $e) {
            $output->error($e->getMessage());

            return 1;
        }

        $appName = basename($target);
        $output->success("Application created at {$target}");
        $output->newLine();
        $output->writeln('Next steps:');
        $output->writeln("  cd {$appName}");
        $output->writeln('  composer install');
        $output->writeln('  php exora migrate');
        $output->writeln('  php exora serve');

        return 0;
    }

    protected function createProject(string $target, Output $output): int
    {
        $code = $this->runComposer(['create-project', 'exora/app', $target]);

        if ($code !== 0) {
            $output->error('composer create-project failed. Check that Composer is installed and exora/app is reachable.');

            return 1;
        }

        $output->success("Application created at {$target}");

        return 0;
    }

    /**
     * @param list<string> $arguments
     */
    protected function runComposer(array $arguments): int
    {
        $code = 1;
        passthru('composer ' . implode(' ', array_map('escapeshellarg', $arguments)), $code);

        return $code;
    }

    protected function skeletonPath(): string
    {
        $app = Application::getInstance();

        if ($app !== null) {
            $bundled = $app->basePath('skeleton');

            if (is_dir($bundled)) {
                return $bundled;
            }
        }

        // packages/console/src/Commands -> framework root
        return dirname(__DIR__, 4) . DIRECTORY_SEPARATOR . 'skeleton';
    }

    protected function copyDirectory(string $source, string $target): void
    {
        if (!is_dir($target) && !@mkdir($target, 0775, true) && !is_dir($target)) {
            throw new RuntimeException("Unable to create directory [{$target}].");
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($iterator as $item) {
            if (!$item instanceof \SplFileInfo) {
                continue;
            }

            $relative = substr($item->getPathname(), strlen($source) + 1);
            $destination = $target . DIRECTORY_SEPARATOR . $relative;

            if ($item->isDir()) {
                if (!is_dir($destination) && !@mkdir($destination, 0775, true) && !is_dir($destination)) {
                    throw new RuntimeException("Unable to create directory [{$destination}].");
                }

                continue;
            }

            $dir = dirname($destination);

            if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
                throw new RuntimeException("Unable to create directory [{$dir}].");
            }

            if (copy($item->getPathname(), $destination) === false) {
                throw new RuntimeException("Unable to copy [{$relative}].");
            }
        }
    }

    protected function writeEnv(string $target): void
    {
        $example = $target . DIRECTORY_SEPARATOR . '.env.example';

        if (!is_file($example)) {
            return;
        }

        $env = (string) file_get_contents($example);
        $key = Encrypter::generateKey();
        $env = (string) preg_replace('/^APP_KEY=.*$/m', 'APP_KEY=base64:' . $key, $env);

        file_put_contents($target . DIRECTORY_SEPARATOR . '.env', $env);
    }

    /**
     * Point the new project's Composer path repository at this framework
     * checkout, so it can be tried before (or without) publishing.
     */
    protected function writeComposerRepositories(string $target): void
    {
        $composerPath = $target . DIRECTORY_SEPARATOR . 'composer.json';

        if (!is_file($composerPath)) {
            return;
        }

        $data = json_decode((string) file_get_contents($composerPath), true);

        if (!is_array($data)) {
            return;
        }

        $target = realpath($target) ?: $target;
        $data['repositories'] = [
            [
                'type' => 'path',
                'url' => $this->relativePath($target, dirname(__DIR__, 4)),
                'options' => ['symlink' => true],
            ],
        ];

        file_put_contents($composerPath, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    }

    protected function relativePath(string $from, string $to): string
    {
        $fromParts = array_values(array_filter(explode('/', str_replace('\\', '/', $from))));
        $toParts = array_values(array_filter(explode('/', str_replace('\\', '/', $to))));
        $common = 0;

        while (isset($fromParts[$common], $toParts[$common]) && $fromParts[$common] === $toParts[$common]) {
            $common++;
        }

        // Nothing shared (another Windows drive): only an absolute path works.
        if ($common === 0) {
            return str_replace('\\', '/', $to);
        }

        $up = array_fill(0, count($fromParts) - $common, '..');

        return implode('/', [...$up, ...array_slice($toParts, $common)]);
    }
}
