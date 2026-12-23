<?php

declare(strict_types=1);

namespace Exora\Tests\Console;

use Exora\Console\Application;
use Exora\Console\Commands\DocsCheckCommand;
use Exora\Console\Commands\NewCommand;
use Exora\Console\Output;
use Exora\Core\Application as CoreApplication;
use PHPUnit\Framework\TestCase;

class ReleaseToolsTest extends TestCase
{
    protected string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/exora-release-' . uniqid();
        mkdir($this->base, 0775, true);

        $app = new CoreApplication($this->base);
        $app->instance('config', new \Exora\Core\Config\Repository(['app' => ['env' => 'testing', 'debug' => true]]));
    }

    protected function tearDown(): void
    {
        CoreApplication::setInstance(null);
        $this->removeDirectory($this->base);
    }

    protected function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $dir . '/' . $item;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }

        rmdir($dir);
    }

    protected function write(string $relative, string $content): void
    {
        $path = $this->base . '/' . $relative;
        $dir = dirname($path);

        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        file_put_contents($path, $content);
    }

    public function test_docs_check_passes_for_valid_documentation(): void
    {
        $this->write('docs/README.md', "# Docs\n- [Arsitektur](01-arsitektur/ringkasan.md)\n- [Keputusan](05-keputusan/0001-pakai-sqlite.md)\n");
        $this->write('docs/01-arsitektur/ringkasan.md', '# Arsitektur');
        $this->write('docs/05-keputusan/0001-pakai-sqlite.md', '# 0001');
        $this->write('CHANGELOG.md', "## [1.0.0] - 2026-12-23\n\n### Ditambah\n\n- Fitur.\n");
        $this->write('README.md', '# App');
        $this->write('AGENTS.md', '# Agents');

        $this->assertSame([], (new DocsCheckCommand())->check($this->base));
    }

    public function test_docs_check_reports_issues(): void
    {
        $this->write('docs/README.md', "# Docs\n");
        $this->write('docs/01-arsitektur/BadName.md', '# Bad');
        $this->write('docs/05-keputusan/1-keputusan.md', '# no number');
        $this->write('docs/01-arsitektur/ringkasan.md', '# Not listed in readme');
        $this->write('NOTES.md', '# outside docs');
        $this->write('CHANGELOG.md', "## [1.0.0] - 2026-12-23\n\n### Tambahan\n\n- wrong section\n");

        $errors = implode("\n", (new DocsCheckCommand())->check($this->base));

        $this->assertStringContainsString('Markdown file outside docs/: NOTES.md', $errors);
        $this->assertStringContainsString('Invalid documentation file name: docs/01-arsitektur/BadName.md', $errors);
        $this->assertStringContainsString('four-digit number: docs/05-keputusan/1-keputusan.md', $errors);
        $this->assertStringContainsString('does not list: 01-arsitektur/ringkasan.md', $errors);
        $this->assertStringContainsString('unknown section [Tambahan]', $errors);
    }

    public function test_docs_check_command_returns_exit_code(): void
    {
        $this->write('docs/README.md', "# Docs\n");
        $this->write('CHANGELOG.md', "## [1.0.0] - 2026-12-23\n\n### Ditambah\n\n- ok\n");

        $command = new DocsCheckCommand();
        $stream = fopen('php://memory', 'r+b');
        $this->assertIsResource($stream);
        $output = new Output($stream);

        $this->assertSame(0, $command->handle(new \Exora\Console\Input(['exora', 'docs:check']), $output));

        $this->write('STRAY.md', '# stray');
        rewind($stream);
        $this->assertSame(1, $command->handle(new \Exora\Console\Input(['exora', 'docs:check']), $output));
        rewind($stream);
        $text = (string) stream_get_contents($stream);
        $this->assertStringContainsString('STRAY.md', $text);
        fclose($stream);
    }

    public function test_new_command_creates_application_from_skeleton(): void
    {
        $console = new Application('Exora', '1.0.0');
        $console->add(new NewCommand());

        $stream = fopen('php://memory', 'r+b');
        $this->assertIsResource($stream);
        $output = new Output($stream);
        $target = $this->base . '/my-app';

        $code = $console->run(['exora', 'new', $target, '--dev'], $output);
        $this->assertSame(0, $code);

        $this->assertFileExists($target . '/composer.json');
        $this->assertFileExists($target . '/public/index.php');
        $this->assertFileExists($target . '/exora');
        $this->assertFileExists($target . '/AGENTS.md');
        $this->assertFileExists($target . '/docs/README.md');
        $this->assertFileExists($target . '/routes/web.php');

        $env = (string) file_get_contents($target . '/.env');
        $this->assertMatchesRegularExpression('/^APP_KEY=base64:.+$/m', $env);

        $composer = json_decode((string) file_get_contents($target . '/composer.json'), true);
        $this->assertSame('path', $composer['repositories'][0]['type'] ?? null);
        $this->assertSame('MIT', $composer['license'] ?? null);
        $this->assertFileExists($target . '/storage/.gitkeep');

        // Generated app passes docs:check.
        $this->assertSame([], (new DocsCheckCommand())->check($target));

        // Refuses non-empty target.
        $this->assertSame(1, $console->run(['exora', 'new', $target], $output));

        // Without --dev no local repository is written.
        $this->assertSame(0, $console->run(['exora', 'new', $this->base . '/public-app'], $output));
        $public = json_decode((string) file_get_contents($this->base . '/public-app/composer.json'), true);
        $this->assertIsArray($public);
        $this->assertArrayNotHasKey('repositories', $public);
        fclose($stream);
    }

    public function test_new_command_uses_create_project_without_a_bundled_skeleton(): void
    {
        $command = new class () extends NewCommand {
            /** @var list<string> */
            public array $ran = [];

            protected function skeletonPath(): string
            {
                return __DIR__ . '/missing';
            }

            protected function runComposer(array $arguments): int
            {
                $this->ran = $arguments;

                return 0;
            }
        };
        $stream = fopen('php://memory', 'r+b');
        $this->assertIsResource($stream);
        $target = $this->base . '/released';

        $this->assertSame(0, $command->handle(new \Exora\Console\Input(['exora', $target]), new Output($stream)));
        $this->assertSame(['create-project', 'exora/app', $target], $command->ran);
        fclose($stream);
    }
}
