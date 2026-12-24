<?php

declare(strict_types=1);

namespace Exora\Tests\Console;

use Exora\Console\Commands\VibeUndoCommand;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Console\Support\Checkpoints;
use Exora\Core\Application;
use PHPUnit\Framework\TestCase;

class CheckpointTest extends TestCase
{
    private string $base = '';

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/exora-checkpoint-' . bin2hex(random_bytes(6));
        mkdir($this->base);
        $this->write('.env', "APP_ENV=local\n");
        $this->write('routes/web.php', 'first');
        $this->write('app/Models/User.php', 'user');
    }

    protected function tearDown(): void
    {
        Application::setInstance(null);
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->base, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($items as $item) {
            $item->isDir() ? rmdir((string) $item) : unlink((string) $item);
        }

        rmdir($this->base);
    }

    public function test_going_back_restores_changed_removed_and_new_files_and_can_be_reversed(): void
    {
        $checkpoints = new Checkpoints($this->base);
        $id = $checkpoints->create('start')['id'];

        $this->write('routes/web.php', 'broken');
        unlink($this->base . '/app/Models/User.php');
        $this->write('app/Services/Billing/Invoice.php', 'new');

        $this->assertSame(
            ['changed' => ['routes/web.php'], 'missing' => ['app/Models/User.php'], 'added' => ['app/Services/Billing/Invoice.php']],
            $checkpoints->diff($id),
        );

        $back = $checkpoints->restore($id);
        $this->assertSame('first', $this->read('routes/web.php'));
        $this->assertSame('user', $this->read('app/Models/User.php'));
        $this->assertDirectoryDoesNotExist($this->base . '/app/Services');
        $this->assertDirectoryExists($this->base . '/app');

        $checkpoints->restore($back);
        $this->assertSame('broken', $this->read('routes/web.php'));
        $this->assertSame('new', $this->read('app/Services/Billing/Invoice.php'));
        $this->assertFileDoesNotExist($this->base . '/app/Models/User.php');
    }

    public function test_secrets_data_and_packages_are_never_copied_or_touched(): void
    {
        foreach (['vendor/a/b.php', 'node_modules/x.js', 'storage/logs/x.log', 'database/database.sqlite', 'config/private.key', '.env.backup'] as $path) {
            $this->write($path, 'keep');
        }

        $this->write('.env.example', 'APP_ENV=local');
        $checkpoints = new Checkpoints($this->base);
        $made = $checkpoints->create();
        $files = array_keys($made['files']);
        sort($files);
        $this->assertSame(['.env.example', 'app/Models/User.php', 'routes/web.php'], $files);

        $this->write('.env', 'changed');
        $this->write('database/database.sqlite', 'rows added later');
        $this->write('vendor/a/new.php', 'installed');
        $checkpoints->restore($made['id']);
        $this->assertSame('changed', $this->read('.env'));
        $this->assertSame('rows added later', $this->read('database/database.sqlite'));
        $this->assertFileExists($this->base . '/vendor/a/new.php');
    }

    public function test_a_file_too_large_at_either_moment_is_left_alone(): void
    {
        $this->write('public/shrinks.bin', str_repeat('x', 50));
        $checkpoints = new Checkpoints($this->base, 20);
        $made = $checkpoints->create();
        $this->assertSame(['public/shrinks.bin'], $made['skipped']);

        $this->write('public/shrinks.bin', 'small');
        $this->write('routes/web.php', str_repeat('y', 50));
        $checkpoints->restore($made['id']);
        $this->assertSame('small', $this->read('public/shrinks.bin'));
        $this->assertSame(str_repeat('y', 50), $this->read('routes/web.php'));
    }

    public function test_only_the_newest_are_kept(): void
    {
        $checkpoints = new Checkpoints($this->base);

        for ($i = 0; $i <= Checkpoints::KEEP + 1; $i++) {
            $this->write('routes/web.php', "version {$i}");
            $checkpoints->create((string) $i);
        }

        $this->assertCount(Checkpoints::KEEP, $checkpoints->all());
        // One per kept version of the route, and the model they share.
        $this->assertCount(Checkpoints::KEEP + 1, glob($this->base . '/storage/vibe/objects/*') ?: []);
    }

    public function test_the_command_asks_before_it_deletes_anything(): void
    {
        new Application($this->base);
        (new Checkpoints($this->base))->create('start');
        $this->write('extra.php', 'mine');

        [$code, $text] = $this->undo([], "t\n");
        $this->assertSame(1, $code);
        $this->assertStringContainsString('extra.php', $text);
        $this->assertFileExists($this->base . '/extra.php');

        [$code] = $this->undo([], "y\n");
        $this->assertSame(0, $code);
        $this->assertFileDoesNotExist($this->base . '/extra.php');

        // Again: the copy made by the undo is not what "undo" goes to.
        [$code] = $this->undo(['force' => true], '');
        $this->assertSame(0, $code);
        $this->assertFileDoesNotExist($this->base . '/extra.php');
    }

    public function test_it_refuses_outside_local(): void
    {
        new Application($this->base);
        (new Checkpoints($this->base))->create('start');
        $this->write('.env', "APP_ENV=production\n");
        $this->write('routes/web.php', 'live');

        $this->assertSame(1, $this->undo(['force' => true], '')[0]);
        $this->assertSame('live', $this->read('routes/web.php'));
    }

    /**
     * @param array<string, bool> $options
     *
     * @return array{int, string}
     */
    private function undo(array $options, string $answer): array
    {
        $stdin = fopen('php://memory', 'w+');
        $stream = fopen('php://memory', 'w+');
        $this->assertIsResource($stdin);
        $this->assertIsResource($stream);
        fwrite($stdin, $answer);
        rewind($stdin);
        $code = (new VibeUndoCommand($stdin, true))->handle(new Input(['exora', ...array_map(static fn (string $name): string => "--{$name}", array_keys($options))]), new Output($stream));
        rewind($stream);

        return [$code, (string) stream_get_contents($stream)];
    }

    private function write(string $path, string $contents): void
    {
        $file = "{$this->base}/{$path}";
        is_dir(dirname($file)) || mkdir(dirname($file), 0777, true);
        file_put_contents($file, $contents);
    }

    private function read(string $path): string
    {
        return (string) file_get_contents("{$this->base}/{$path}");
    }
}
