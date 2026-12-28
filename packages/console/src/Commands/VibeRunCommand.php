<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Ai\AiManager;
use Exora\Ai\Contracts\AiProvider;
use Exora\Ai\Http\HttpException;
use Exora\Console\Input;
use Exora\Console\Mcp\Tools;
use Exora\Console\Output;
use Exora\Console\Support\Checkpoints;
use Exora\Console\Support\Vibe;
use Exora\Console\Vibe\Diff;
use Exora\Console\Vibe\VibeAgent;
use Exora\Console\Vibe\Workspace;
use Exora\Core\Support\Locale;

/**
 * php exora vibe "add a phone number to customers"
 *
 * The assistant proposes; nothing is written until the developer has seen the
 * difference and agreed. A checkpoint is made first.
 */
class VibeRunCommand extends VibeCommand
{
    protected string $name = 'vibe';

    protected string $description = 'Let the AI change the project, after you approve the difference ("request" --no-test)';

    protected ?array $accepts = ['no-test'];

    /** @var resource|null */
    private $stdin;

    /**
     * @param resource|null $stdin
     * @param bool|null     $interactive null: ask only when stdin is a terminal
     */
    public function __construct($stdin = null, private readonly ?bool $interactive = null, private readonly ?AiProvider $provider = null)
    {
        $this->stdin = $stdin ?? (defined('STDIN') ? STDIN : null);
    }

    public function handle(Input $input, Output $output): int
    {
        $request = trim(implode(' ', array_map('strval', $input->arguments())));

        $problem = match (true) {
            !$this->local() => Locale::choose('vibe hanya untuk APP_ENV=local.', 'vibe is for APP_ENV=local only.'),
            !(new Vibe($this->app()->basePath()))->enabled() => Locale::choose('Aktifkan dulu: php exora vibe:enable', 'Turn it on first: php exora vibe:enable'),
            $request === '' => Locale::choose('Cara pakai: php exora vibe "apa yang ingin dibuat"', 'Usage: php exora vibe "what you want made"'),
            // Without someone to approve, asking the AI would only cost money.
            $this->stdin === null || $input->hasOption('no-interaction') || !($this->interactive ?? stream_isatty($this->stdin))
                => Locale::choose('vibe perlu terminal untuk meminta persetujuanmu.', 'vibe needs a terminal to ask for your approval.'),
            default => null,
        };

        if ($problem !== null) {
            $output->error($problem);

            return 1;
        }

        try {
            return $this->work($request, $input, $output);
        } catch (\RuntimeException $e) {
            $output->error(Diff::visible($e->getMessage()));

            if ($e instanceof HttpException && $e->status === 401) {
                $this->explainRejectedKey($output);
            }

            return 1;
        }
    }

    private function work(string $request, Input $input, Output $output): int
    {
        $app = $this->app();
        $provider = $this->provider ?? $this->configuredProvider($output);
        $tools = new Tools($app);
        $workspace = new Workspace($app->basePath(), $tools->redactor());
        $guide = $app->basePath(Vibe::GUIDE);
        $agent = (new VibeAgent(
            $workspace,
            $tools,
            is_file($guide) ? (string) file_get_contents($guide) : '',
            Locale::choose('Indonesian', 'English'),
            static fn (string $line) => $output->writeln('  ' . Diff::visible($line)),
        ))->provider($provider);

        $result = $agent->run($request);
        $output->writeln();
        $output->writeln(Diff::visible($result->text));
        $output->comment("Token: {$result->inputTokens()} in, {$result->outputTokens()} out");

        // A cut-off or refused answer may have left the work half done.
        if (in_array($result->finishReason, ['length', 'refusal'], true)) {
            $output->error(Locale::choose(
                "Jawaban AI tidak selesai ({$result->finishReason}); tidak ada yang ditulis. Coba permintaan yang lebih kecil.",
                "The AI did not finish ({$result->finishReason}); nothing was written. Try a smaller request.",
            ));

            return 1;
        }

        $changes = $workspace->changes();

        if ($changes === []) {
            $output->info(Locale::choose('Tidak ada perubahan file.', 'No file changes.'));

            return 0;
        }

        $this->show($changes, $output);
        $count = count($changes);

        if (!$this->confirmed($output, Locale::choose("Terapkan perubahan pada {$count} file?", "Apply the changes to {$count} files?"))) {
            $output->info(Locale::choose('Tidak ada yang ditulis.', 'Nothing was written.'));

            return 1;
        }

        $paths = [];

        // Every deletion is asked about by name.
        foreach ($changes as $path => $change) {
            if ($change['after'] !== null || $this->confirmed($output, Locale::choose("Hapus {$path}?", "Delete {$path}?"))) {
                $paths[] = $path;
            }
        }

        $checkpoint = (new Checkpoints($app->basePath()))->create("vibe: {$request}")['id'];
        $workspace->apply($paths);
        $output->success(Locale::choose(
            "Ditulis. Kembali seperti semula: php exora vibe:undo {$checkpoint}",
            "Written. To take it back: php exora vibe:undo {$checkpoint}",
        ));

        if (preg_grep('#^database/migrations/#', $paths) !== []) {
            $output->comment(Locale::choose('Ada migrasi baru. Periksa, lalu: php exora migrate', 'There are migrations. Check them, then: php exora migrate'));
        }

        if (in_array('composer.json', $paths, true)) {
            $output->comment(Locale::choose('composer.json berubah. Periksa, lalu: composer update', 'composer.json changed. Check it, then: composer update'));
        }

        return $input->hasOption('no-test') ? 0 : $this->check($paths, $output);
    }

    /**
     * @param array<string, array{before: ?string, after: ?string}> $changes
     */
    private function show(array $changes, Output $output): void
    {
        foreach ($changes as $path => $change) {
            $kind = match (true) {
                $change['before'] === null => Locale::choose(' (baru)', ' (new)'),
                $change['after'] === null => Locale::choose(' (DIHAPUS)', ' (DELETE)'),
                default => '',
            };
            $output->writeln();
            $output->writeln('=== ' . Diff::visible($path) . $kind);

            foreach (Diff::lines($change['before'] ?? '', $change['after'] ?? '') as $line) {
                $output->writeln(Diff::visible($line));
            }
        }

        $output->writeln();
    }

    private function configuredProvider(Output $output): AiProvider
    {
        $app = $this->app();
        $manager = $app->has(AiManager::class) ? $app->make(AiManager::class) : null;

        if (!$manager instanceof AiManager) {
            throw new \RuntimeException(Locale::choose('exora/ai tidak aktif di proyek ini.', 'exora/ai is not set up in this project.'));
        }

        $name = $manager->getDefaultProvider();
        $config = (array) $app->config("ai.providers.{$name}", []);
        $model = (string) ($config['model'] ?? '');

        if ($name !== 'fake' && (string) ($config['api_key'] ?? '') === '') {
            $key = strtoupper($name) . '_API_KEY';

            throw new \RuntimeException(Locale::choose(
                "API key belum diisi. Isi {$key} di .env (provider dipilih lewat AI_PROVIDER).",
                "No API key. Set {$key} in .env (AI_PROVIDER picks the provider).",
            ));
        }

        $to = $this->host($name, $config);

        $output->comment(Locale::choose(
            "Permintaanmu, file yang dibaca AI, dan skema database dikirim ke {$to} ({$model}). .env tidak.",
            "Your request, the files the AI reads, and the database schema are sent to {$to} ({$model}). .env is not.",
        ));

        return $manager->provider();
    }

    /**
     * Where requests really go: a compatible service is not the provider the
     * driver is named after.
     *
     * @param array<mixed> $config
     */
    private function host(string $name, array $config): string
    {
        $address = (string) ($config['base_url'] ?? '');

        return (string) (parse_url($address, PHP_URL_HOST) ?: match ($config['driver'] ?? $name) {
            'anthropic' => 'api.anthropic.com',
            'openai' => 'api.openai.com',
            default => $name,
        });
    }

    private function explainRejectedKey(Output $output): void
    {
        $app = $this->app();
        $manager = $app->has(AiManager::class) ? $app->make(AiManager::class) : null;

        if (!$manager instanceof AiManager) {
            return;
        }

        $name = $manager->getDefaultProvider();
        $to = $this->host($name, (array) $app->config("ai.providers.{$name}", []));
        $prefix = strtoupper($name);

        $output->writeln(Locale::choose(
            "Key ditolak oleh {$to}. Periksa {$prefix}_API_KEY, dan {$prefix}_BASE_URL bila key itu dari penyedia lain.",
            "{$to} rejected the key. Check {$prefix}_API_KEY, and {$prefix}_BASE_URL if the key is from another service.",
        ));
    }

    private function confirmed(Output $output, string $question): bool
    {
        $output->write($question . Locale::choose(' (y/t) [t]: ', ' (y/n) [n]: '));

        return $this->stdin !== null && strtolower(trim((string) fgets($this->stdin))) === 'y';
    }

    /**
     * Syntax of what was written, then the project's tests.
     *
     * @param list<string> $paths
     */
    private function check(array $paths, Output $output): int
    {
        $base = $this->app()->basePath();

        foreach ($paths as $path) {
            if (str_ends_with($path, '.php') && is_file("{$base}/{$path}")) {
                [$code, $text] = $this->execute([PHP_BINARY, '-l', "{$base}/{$path}"], $base);

                if ($code !== 0) {
                    $output->error(Diff::visible(trim($text)));

                    return 1;
                }
            }
        }

        if (!is_file("{$base}/vendor/bin/phpunit")) {
            return 0;
        }

        $output->writeln(Locale::choose('Menjalankan test...', 'Running the tests...'));
        [$code, $text] = $this->execute([PHP_BINARY, "{$base}/vendor/bin/phpunit", '--colors=never'], $base);
        $output->writeln(Diff::visible(str_replace("\r\n", "\n", trim($text))));

        if ($code !== 0) {
            $output->error(Locale::choose('Test gagal. Perbaiki, atau kembalikan dengan vibe:undo.', 'Tests failed. Fix it, or take it back with vibe:undo.'));
        }

        return $code === 0 ? 0 : 1;
    }

    /**
     * @param list<string> $command
     *
     * @return array{int, string}
     */
    private function execute(array $command, string $directory): array
    {
        $out = tmpfile();

        if ($out === false) {
            return [1, 'Could not create a temporary file.'];
        }

        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => $out, 2 => $out], $pipes, $directory);

        if ($process === false) {
            return [1, 'Could not start PHP.'];
        }

        fclose($pipes[0]);
        $code = proc_close($process);
        rewind($out);
        $text = (string) stream_get_contents($out);
        fclose($out);

        return [$code, $text];
    }
}
