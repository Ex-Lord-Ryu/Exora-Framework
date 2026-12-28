<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Mcp\Server;
use Exora\Console\Mcp\Tools;
use Exora\Console\Output;
use Exora\Console\Support\Vibe;
use Exora\Core\Application;

/**
 * The MCP server an assistant starts itself (see .mcp.json). Each tool call runs
 * in a new PHP process, so routes and code written a moment ago are seen, and a
 * broken file is reported instead of ending the server.
 */
class VibeMcpCommand extends VibeCommand
{
    private const MARK = '@@exora-mcp@@';

    protected string $name = 'vibe:mcp';

    protected string $description = 'Read-only MCP server for AI assistants (started by the assistant)';

    protected ?array $accepts = ['tool', 'args'];

    public function handle(Input $input, Output $output): int
    {
        // Standard output carries the protocol: nothing else may appear on it.
        ini_set('display_errors', 'stderr');
        $tool = $input->option('tool');

        if (is_string($tool)) {
            echo "\n" . self::MARK . json_encode($this->runHere($tool, (string) $input->option('args', '')), JSON_INVALID_UTF8_SUBSTITUTE);

            return 0;
        }

        (new Server($this->runInNewProcess(...), Application::VERSION))->serve(STDIN, STDOUT);

        return 0;
    }

    /**
     * @return array{string, bool} the text, and whether it failed
     */
    public function runHere(string $tool, string $hexArguments): array
    {
        if (!$this->local() || !(new Vibe($this->app()->basePath()))->enabled()) {
            return ['Vibe is off for this project. The developer can turn it on with "php exora vibe:enable" (APP_ENV=local only).', true];
        }

        $tools = new Tools($this->app());
        $arguments = json_decode((string) @hex2bin($hexArguments), true);

        try {
            return [$tools->call($tool, is_array($arguments) ? $arguments : []), false];
        } catch (\Throwable $e) {
            return [$tools->redactor()->text($e->getMessage()), true];
        }
    }

    /**
     * @param array<mixed> $arguments
     *
     * @return array{string, bool}
     */
    private function runInNewProcess(string $tool, array $arguments): array
    {
        $out = tmpfile();

        if ($out === false) {
            return ['Could not create a temporary file.', true];
        }

        $process = proc_open(
            [PHP_BINARY, $this->app()->basePath('exora'), $this->name, "--tool={$tool}", '--args=' . bin2hex((string) json_encode($arguments))],
            [0 => ['pipe', 'r'], 1 => $out, 2 => $out],
            $pipes,
            $this->app()->basePath(),
        );

        if ($process === false) {
            return ['Could not start PHP.', true];
        }

        fclose($pipes[0]);
        proc_close($process);
        rewind($out);
        $text = (string) stream_get_contents($out);
        fclose($out);

        $at = strrpos($text, self::MARK);
        $reply = $at === false ? null : json_decode(substr($text, $at + strlen(self::MARK)), true);

        if (is_array($reply) && is_string($reply[0] ?? null)) {
            return [$reply[0], (bool) ($reply[1] ?? true)];
        }

        // The application does not boot: that message is what the assistant needs.
        return ['The application failed to start: ' . (new Tools($this->app()))->redactor()->text(substr(trim($text), 0, 2000)), true];
    }
}
