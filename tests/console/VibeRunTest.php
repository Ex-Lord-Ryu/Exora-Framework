<?php

declare(strict_types=1);

namespace Exora\Tests\Console;

use Exora\Ai\AiResponse;
use Exora\Ai\Provider\FakeProvider;
use Exora\Ai\ToolCall;
use Exora\Console\Commands\VibeRunCommand;
use Exora\Console\Input;
use Exora\Console\Mcp\Redactor;
use Exora\Console\Output;
use Exora\Console\Support\Checkpoints;
use Exora\Console\Support\Vibe;
use Exora\Console\Vibe\Diff;
use Exora\Console\Vibe\Workspace;
use Exora\Core\Application;
use Exora\Core\Config\Repository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class VibeRunTest extends TestCase
{
    private string $base = '';

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/exora-vibe-' . bin2hex(random_bytes(6));
        mkdir($this->base);
        $this->write('.env', "APP_ENV=local\nDB_PASSWORD=topsecretpw\n");
        $this->write('routes/web.php', "<?php\n// home\n");
        $this->write('app/Old.php', "<?php\n");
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

    #[DataProvider('closed')]
    public function test_closed_paths_cannot_be_read_or_written(string $path): void
    {
        $workspace = $this->workspace();

        foreach ([fn () => $workspace->read($path), fn () => $workspace->write($path, 'x'), fn () => $workspace->delete($path)] as $attempt) {
            try {
                $attempt();
                $this->fail("{$path} was open.");
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('not open', $e->getMessage());
            }
        }

        $this->assertSame([], $workspace->changes());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function closed(): array
    {
        $paths = ['.env', '.ENV', '.env.', '.env.local', './.env', 'app/../.env', '../outside.php', '/etc/passwd', 'C:/x.php',
            'app\\..\\.env', 'ENV~1', 'app/x.php:stream', 'vendor/autoload.php', 'VENDOR/a.php', 'storage/logs/a.log',
            '.git/config', '.mcp.json', '.claude/settings.json', 'bootstrap/cache/config.php', 'auth.json', 'server.key',
            'database/database.sqlite', "app/a\nb.php", ''];

        return array_combine($paths, array_map(static fn (string $path): array => [$path], $paths));
    }

    public function test_changes_are_only_staged_until_applied_and_secrets_stay_put(): void
    {
        $this->write('config/mail.php', "<?php\r\nreturn ['password' => 'topsecretpw', 'host' => 'a'];\r\n");
        $workspace = $this->workspace();

        $this->assertStringNotContainsString('topsecretpw', $workspace->read('config/mail.php'));
        $this->assertSame([], $workspace->search('topsecretpw'));

        // An edit keeps the value the assistant never saw, and the line endings.
        $workspace->edit('config/mail.php', "'host' => 'a'", "'host' => 'b'");
        $workspace->write('app/New.php', "<?php\n");
        $workspace->delete('app/Old.php');
        $this->assertFileDoesNotExist($this->base . '/app/New.php');
        $this->assertSame(['app/New.php', 'config/mail.php', 'routes/web.php'], $workspace->files());

        try {
            $workspace->write('config/other.php', 'password: ' . Redactor::HIDDEN);
            $this->fail('A placeholder was written.');
        } catch (\RuntimeException) {
        }

        $workspace->apply(array_keys($workspace->changes()));
        $this->assertSame("<?php\r\nreturn ['password' => 'topsecretpw', 'host' => 'b'];\r\n", $this->read('config/mail.php'));
        $this->assertFileDoesNotExist($this->base . '/app/Old.php');
    }

    public function test_a_file_changed_meanwhile_stops_everything(): void
    {
        $workspace = $this->workspace();
        $workspace->write('app/New.php', 'new');
        $workspace->write('routes/web.php', 'proposed');
        $this->write('routes/web.php', 'typed by the developer');

        try {
            $workspace->apply(array_keys($workspace->changes()));
            $this->fail('Applied over newer work.');
        } catch (\RuntimeException) {
        }

        $this->assertSame('typed by the developer', $this->read('routes/web.php'));
        $this->assertFileDoesNotExist($this->base . '/app/New.php');
    }

    public function test_the_difference_shows_every_change_and_nothing_can_hide(): void
    {
        $this->assertSame(['@@ -1 +1 @@', ' a', '-b', '+B', ' c'], Diff::lines("a\nb\nc\n", "a\nB\nc\n"));
        $this->assertSame(['@@ -1 +1 @@', '+x'], Diff::lines('', "x\n"));
        $this->assertSame('a\u{1B}[2Kb\u{D}c\u{202E}', Diff::visible("a\x1b[2Kb\rc\u{202E}"));
    }

    public function test_nothing_is_written_without_a_yes(): void
    {
        [$code, $text] = $this->vibe($this->provider(), "t\n");

        $this->assertSame(1, $code, $text);
        $this->assertStringContainsString('+<?php // new', $text);
        $this->assertStringContainsString('Saya tambahkan.', $text);
        $this->assertFileDoesNotExist($this->base . '/app/New.php');
        $this->assertFileExists($this->base . '/app/Old.php');
    }

    public function test_approved_changes_are_written_after_a_checkpoint_and_each_deletion_is_asked(): void
    {
        // Yes to the changes, no to the deletion.
        [$code, $text] = $this->vibe($this->provider(), "y\nt\n");

        $this->assertSame(0, $code, $text);
        $this->assertSame("<?php // new\n", $this->read('app/New.php'));
        $this->assertFileExists($this->base . '/app/Old.php');
        $this->assertCount(1, (new Checkpoints($this->base))->all());
    }

    public function test_a_cut_off_answer_writes_nothing(): void
    {
        $provider = new FakeProvider();
        $provider->respondWithToolCalls([new ToolCall('1', 'write_file', ['path' => 'app/New.php', 'content' => 'half'])]);
        $provider->push(new AiResponse('...', [], 'length'));

        $this->assertSame(1, $this->vibe($provider, "y\n")[0]);
        $this->assertFileDoesNotExist($this->base . '/app/New.php');
    }

    public function test_the_ai_is_not_called_when_it_cannot_be_approved_or_outside_local(): void
    {
        $provider = $this->provider();
        $this->assertSame(1, $this->vibe($provider, '', false)[0]);
        $this->assertSame(1, $this->vibe($provider, "y\n", true, 'production')[0]);
        $this->assertSame([], $provider->recorded());
    }

    private function provider(): FakeProvider
    {
        $provider = new FakeProvider();
        $provider->respondWithToolCalls([
            new ToolCall('1', 'write_file', ['path' => 'app/New.php', 'content' => "<?php // new\n"]),
            new ToolCall('2', 'delete_file', ['path' => 'app/Old.php']),
        ]);
        $provider->respondWith('Saya tambahkan.');

        return $provider;
    }

    /**
     * @return array{int, string}
     */
    private function vibe(FakeProvider $provider, string $answers, bool $terminal = true, string $env = 'local'): array
    {
        $app = new Application($this->base);
        $app->instance('config', new Repository(['app' => ['env' => $env, 'locale' => 'id']]));
        (new Vibe($this->base))->enable();
        $stdin = fopen('php://memory', 'w+');
        $stream = fopen('php://memory', 'w+');
        $this->assertIsResource($stdin);
        $this->assertIsResource($stream);
        fwrite($stdin, $answers);
        rewind($stdin);
        $code = (new VibeRunCommand($stdin, $terminal, $provider))
            ->handle(new Input(['exora', 'tambah', 'file', '--no-test']), new Output($stream));
        rewind($stream);

        return [$code, (string) stream_get_contents($stream)];
    }

    private function workspace(): Workspace
    {
        return new Workspace($this->base, new Redactor(['DB_PASSWORD' => 'topsecretpw']));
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
