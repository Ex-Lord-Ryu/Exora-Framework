<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Application;

/**
 * Checks the project's Markdown documentation against the Exora rules:
 *  - all docs live in docs/ (only README.md, AGENTS.md, CHANGELOG.md at root)
 *  - file names are lowercase with hyphens; decision records are numbered 0001-
 *  - docs/README.md lists every doc file in its table of contents
 *  - CHANGELOG.md uses only the sections Ditambah, Diubah, Diperbaiki, Dihapus
 */
class DocsCheckCommand extends Command
{
    protected string $name = 'docs:check';

    protected string $description = 'Check documentation location, naming, and changelog format';

    protected ?array $accepts = [];

    /** @var list<string> */
    protected array $allowedRootFiles = ['README.md', 'AGENTS.md', 'CHANGELOG.md'];

    /** @var list<string> */
    protected array $ignoredDirectories = ['vendor', 'node_modules', 'storage', '.git', 'build', 'dist', 'packages', 'examples', 'skeleton', 'js', 'tests', 'benchmark'];

    public function handle(Input $input, Output $output): int
    {
        $app = Application::getInstance();

        if ($app === null) {
            $output->error('Application has not been bootstrapped.');

            return 1;
        }

        $base = $app->basePath();
        $errors = $this->check($base);

        if ($errors === []) {
            $output->success('Documentation check passed.');

            return 0;
        }

        foreach ($errors as $error) {
            $output->error($error);
        }

        $output->newLine();
        $output->error(count($errors) . ' documentation issue(s) found.');

        return 1;
    }

    /**
     * @return list<string> error messages (empty when the docs are valid)
     */
    public function check(string $base): array
    {
        $errors = [];
        $base = rtrim($base, '/\\');

        // 1. Markdown files must live in docs/ or be one of the allowed root files.
        foreach ($this->findMarkdownFiles($base) as $relative) {
            if (str_starts_with($relative, 'docs/')) {
                continue;
            }

            if (!in_array($relative, $this->allowedRootFiles, true)) {
                $errors[] = "Markdown file outside docs/: {$relative}";
            }
        }

        $docsDir = $base . DIRECTORY_SEPARATOR . 'docs';

        if (!is_dir($docsDir)) {
            $errors[] = 'Missing docs/ directory.';

            return $errors;
        }

        // 2. Naming rules inside docs/.
        $docFiles = [];

        foreach ($this->findMarkdownFiles($docsDir, 'docs') as $relative) {
            $docFiles[] = $relative;
            $path = substr($relative, strlen('docs/'));
            $filename = basename($path);
            $directory = dirname($path);

            if ($filename !== 'README.md' && preg_match('/^[a-z0-9]+(-[a-z0-9]+)*\.md$/', $filename) !== 1) {
                $errors[] = "Invalid documentation file name: {$relative} (use lowercase letters, numbers and hyphens)";
            }

            if ($directory === '05-keputusan' && preg_match('/^\d{4}-[a-z0-9]+(-[a-z0-9]+)*\.md$/', $filename) !== 1) {
                $errors[] = "Decision record must start with a four-digit number: {$relative}";
            }
        }

        // 3. docs/README.md lists every doc file.
        $readmePath = $docsDir . DIRECTORY_SEPARATOR . 'README.md';

        if (!is_file($readmePath)) {
            $errors[] = 'Missing docs/README.md.';
        } else {
            $readme = (string) file_get_contents($readmePath);

            foreach ($docFiles as $relative) {
                $entry = substr($relative, strlen('docs/'));

                if ($entry === 'README.md') {
                    continue;
                }

                if (!str_contains($readme, $entry)) {
                    $errors[] = "docs/README.md does not list: {$entry}";
                }
            }
        }

        // 4. CHANGELOG.md format.
        $changelogPath = $base . DIRECTORY_SEPARATOR . 'CHANGELOG.md';

        if (!is_file($changelogPath)) {
            $errors[] = 'Missing CHANGELOG.md.';
        } else {
            $errors = [...$errors, ...$this->checkChangelog((string) file_get_contents($changelogPath))];
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    protected function checkChangelog(string $content): array
    {
        $errors = [];
        $allowed = ['Ditambah', 'Diubah', 'Diperbaiki', 'Dihapus'];
        $hasVersion = false;

        foreach (preg_split('/\r\n|\r|\n/', $content) ?: [] as $number => $line) {
            if (preg_match('/^##\s+\[?(\d+\.\d+\.\d+[^]]*)\]?/', $line) === 1) {
                $hasVersion = true;
                continue;
            }

            if (preg_match('/^###\s+(.+?)\s*$/', $line, $matches) === 1) {
                if (!in_array($matches[1], $allowed, true)) {
                    $errors[] = 'CHANGELOG.md line ' . ($number + 1) . ": unknown section [{$matches[1]}]. Use only: " . implode(', ', $allowed);
                }
            }
        }

        if (!$hasVersion) {
            $errors[] = 'CHANGELOG.md has no version heading (expected "## [x.y.z] - date").';
        }

        return $errors;
    }

    /**
     * @return list<string> paths relative to $base using forward slashes
     */
    protected function findMarkdownFiles(string $base, string $prefix = ''): array
    {
        $found = [];
        $base = rtrim($base, '/\\');

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS),
                function (\SplFileInfo $file) use ($base): bool {
                    if (!$file->isDir()) {
                        return true;
                    }

                    $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($base) + 1));
                    $name = $file->getFilename();

                    return !in_array($name, $this->ignoredDirectories, true) && !str_starts_with($name, '.');
                },
            ),
        );

        foreach ($iterator as $file) {
            if (!$file instanceof \SplFileInfo || !$file->isFile()) {
                continue;
            }

            if (strtolower($file->getExtension()) !== 'md') {
                continue;
            }

            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($base) + 1));
            $found[] = $prefix !== '' ? $prefix . '/' . $relative : $relative;
        }

        sort($found);

        return $found;
    }
}
