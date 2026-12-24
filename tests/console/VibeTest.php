<?php

declare(strict_types=1);

namespace Exora\Tests\Console;

use Exora\Console\Command;
use Exora\Console\Commands\DocsCheckCommand;
use Exora\Console\Commands\VibeDisableCommand;
use Exora\Console\Commands\VibeEnableCommand;
use Exora\Console\Commands\VibeStatusCommand;
use Exora\Console\Input;
use Exora\Console\Kernel;
use Exora\Console\Output;
use Exora\Console\Support\Vibe;
use Exora\Core\Application;
use PHPUnit\Framework\TestCase;

class VibeTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/exora-vibe-' . bin2hex(random_bytes(6));
        mkdir($this->base . '/docs', 0777, true);
        copy(dirname(__DIR__, 2) . '/skeleton/AGENTS.md', $this->base . '/AGENTS.md');
        file_put_contents($this->base . '/README.md', "# App\n");
        file_put_contents($this->base . '/CHANGELOG.md', "# Changelog\n\n## [1.0.0] - 2026-01-01\n");
        file_put_contents($this->base . '/docs/README.md', "# Docs\r\n\r\n- nothing yet\r\n");
        $this->app('local');
    }

    protected function tearDown(): void
    {
        Application::setInstance(null);
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->base, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);

        foreach ($files as $file) {
            $file->isDir() ? rmdir((string) $file) : unlink((string) $file);
        }

        rmdir($this->base);
    }

    public function test_enable_adds_and_disable_takes_away_only_its_own_part(): void
    {
        $original = $this->read('AGENTS.md');
        $index = $this->read('docs/README.md');

        $this->run_(new VibeEnableCommand());
        $agents = $this->read('AGENTS.md');
        $this->assertStringContainsString('docs/06-ai/exora-guide.md', $agents);
        $this->assertStringContainsString('php exora docs:check', $agents);
        $this->assertStringContainsString('`make:crud`', $this->read(Vibe::GUIDE));
        $this->assertStringContainsString('{{ $value }}', $this->read(Vibe::GUIDE));
        $this->assertStringContainsString("06-ai/exora-guide.md)\r\n", $this->read('docs/README.md'), 'Line endings changed.');
        $this->assertSame([], (new DocsCheckCommand())->check($this->base));
        $this->assertStringContainsString('matches', $this->run_(new VibeStatusCommand()));

        // Running it again changes nothing.
        $this->run_(new VibeEnableCommand());
        $this->assertSame($agents, $this->read('AGENTS.md'));
        $this->assertSame(1, substr_count($this->read('docs/README.md'), 'exora-guide'));

        file_put_contents($this->base . '/' . Vibe::GUIDE, 'from an older version');
        $this->assertStringContainsString('out of date', $this->run_(new VibeStatusCommand()));

        file_put_contents($this->base . '/AGENTS.md', $this->read('AGENTS.md') . "\nMine, added later.\n");
        $this->run_(new VibeDisableCommand());
        $this->assertStringContainsString('Mine, added later.', $this->read('AGENTS.md'));
        $this->assertStringNotContainsString('exora:vibe', $this->read('AGENTS.md'));
        $this->assertTrue(str_starts_with(str_replace("\r\n", "\n", $this->read('AGENTS.md')), rtrim(str_replace("\r\n", "\n", $original))));
        $this->assertSame(rtrim($index), rtrim($this->read('docs/README.md')));
        $this->assertDirectoryDoesNotExist($this->base . '/docs/06-ai');
    }

    public function test_enable_is_refused_outside_local(): void
    {
        $this->app('production');
        $this->assertStringContainsString('APP_ENV=local', $this->run_(new VibeEnableCommand(), 1));
        $this->assertStringNotContainsString('exora:vibe', $this->read('AGENTS.md'));
    }

    /**
     * The guide must not send an assistant after things that do not exist.
     */
    public function test_every_command_and_class_the_guide_names_is_real(): void
    {
        $guide = (string) file_get_contents(dirname(__DIR__, 2) . '/packages/console/resources/vibe/guide.md')
            . file_get_contents(dirname(__DIR__, 2) . '/packages/console/resources/vibe/agents.md');
        $names = array_map(static fn (Command $command): string => $command->name(), (new Kernel(Application::getInstance() ?? $this->fail()))->all());

        preg_match_all('/php exora ([a-z]+:[a-z]+)/', $guide, $commands);
        $this->assertNotEmpty($commands[1]);
        $this->assertSame([], array_values(array_diff($commands[1], $names)));

        preg_match_all('/\\\\?Exora(?:\\\\[A-Za-z]+){2,}/', $guide, $classes);
        $this->assertNotEmpty($classes[0]);

        foreach ($classes[0] as $class) {
            $this->assertTrue(class_exists($class) || interface_exists($class), $class);
        }

        preg_match_all('/`([a-z_]+)\(\)`/', $guide, $helpers);

        foreach (array_diff($helpers[1], ['env']) as $helper) {
            $this->assertTrue(function_exists($helper), $helper . '()');
        }
    }

    private function app(string $env): void
    {
        $app = new Application($this->base);
        $app->instance('config', new \Exora\Core\Config\Repository(['app' => ['env' => $env, 'locale' => 'en']]));
    }

    private function run_(Command $command, int $expected = 0): string
    {
        $stream = fopen('php://memory', 'r+b');
        $this->assertNotFalse($stream);
        $this->assertSame($expected, $command->handle(new Input(['exora']), new Output($stream)));
        rewind($stream);

        return (string) stream_get_contents($stream);
    }

    private function read(string $file): string
    {
        return (string) file_get_contents($this->base . '/' . $file);
    }
}
