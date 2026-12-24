<?php

declare(strict_types=1);

namespace Exora\Console\Mcp;

/**
 * The Model Context Protocol over stdio, tools only: one JSON-RPC message per
 * line. It serves both the stateless revision of 2026-07-28 and the older ones
 * that open with "initialize".
 */
class Server
{
    public const MODERN = '2026-07-28';

    private const LEGACY = ['2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05'];

    private const META = 'io.modelcontextprotocol/';

    private const INSTRUCTIONS = 'Read-only facts about this Exora application: routes, database schema, configuration, recent errors.';

    /**
     * @param \Closure(string, array<mixed>): array{string, bool} $run runs a tool: its text, and whether it failed
     */
    public function __construct(private readonly \Closure $run, private readonly string $version)
    {
    }

    /**
     * @param resource $input
     * @param resource $output
     */
    public function serve($input, $output): void
    {
        while (($line = fgets($input)) !== false) {
            $reply = trim($line) === '' ? null : $this->handle($line);

            if ($reply !== null) {
                fwrite($output, json_encode($reply, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
                fflush($output);
            }
        }
    }

    /**
     * @return array<string, mixed>|null null when nothing is to be answered
     */
    public function handle(string $line): ?array
    {
        $message = json_decode($line, true);

        if (!is_array($message)) {
            return $this->error(null, -32700, 'Parse error');
        }

        $method = $message['method'] ?? null;
        $id = $message['id'] ?? null;

        // Notifications and answers get no reply.
        if (!is_string($method)) {
            return $id !== null && (isset($message['result']) || isset($message['error'])) ? null : $this->error($id, -32600, 'Invalid request');
        }

        if ($id === null) {
            return null;
        }

        $params = is_array($message['params'] ?? null) ? $message['params'] : [];
        $meta = is_array($params['_meta'] ?? null) ? $params['_meta'] : [];
        $asked = $meta[self::META . 'protocolVersion'] ?? null;
        $modern = $asked !== null || $method === 'server/discover';

        if ($modern) {
            if ($asked !== self::MODERN) {
                return $asked === null
                    ? $this->error($id, -32602, 'Missing ' . self::META . 'protocolVersion')
                    : $this->error($id, -32022, 'Unsupported protocol version', ['supported' => [self::MODERN, ...self::LEGACY], 'requested' => $asked]);
            }

            if (!is_array($meta[self::META . 'clientCapabilities'] ?? null)) {
                return $this->error($id, -32602, 'Missing ' . self::META . 'clientCapabilities');
            }
        }

        $info = ['name' => 'exora', 'version' => $this->version];
        $capabilities = ['tools' => new \stdClass()];
        $cache = $modern ? ['ttlMs' => 0, 'cacheScope' => 'private'] : [];

        $result = match ($method) {
            'initialize' => $modern ? null : [
                'protocolVersion' => in_array($params['protocolVersion'] ?? null, self::LEGACY, true) ? $params['protocolVersion'] : self::LEGACY[0],
                'capabilities' => $capabilities,
                'serverInfo' => $info,
                'instructions' => self::INSTRUCTIONS,
            ],
            'ping' => $modern ? null : new \stdClass(),
            'server/discover' => ['supportedVersions' => [self::MODERN], 'capabilities' => $capabilities, 'instructions' => self::INSTRUCTIONS] + $cache,
            'tools/list' => ['tools' => Tools::definitions()] + $cache,
            'tools/call' => $this->call($params),
            default => null,
        };

        if ($result === null) {
            return $this->error($id, -32601, 'Method not found');
        }

        if (is_string($result)) {
            return $this->error($id, -32602, $result);
        }

        if ($modern && is_array($result)) {
            $result = ['resultType' => 'complete'] + $result + ['_meta' => [self::META . 'serverInfo' => $info]];
        }

        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    /**
     * @param array<mixed> $params
     *
     * @return array<string, mixed>|string the result, or why the call is invalid
     */
    private function call(array $params): array|string
    {
        $name = $params['name'] ?? null;

        if (!is_string($name) || !in_array($name, array_column(Tools::definitions(), 'name'), true)) {
            return 'Unknown tool: ' . (is_string($name) ? $name : '');
        }

        [$text, $failed] = ($this->run)($name, is_array($params['arguments'] ?? null) ? $params['arguments'] : []);

        return ['content' => [['type' => 'text', 'text' => $text]], 'isError' => $failed];
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function error(mixed $id, int $code, string $message, array $data = []): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message] + ($data === [] ? [] : ['data' => $data])];
    }
}
