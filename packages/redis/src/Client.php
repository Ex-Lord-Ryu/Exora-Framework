<?php

declare(strict_types=1);

namespace Exora\Redis;

/**
 * A small Redis client on PHP streams: no extension and no package needed.
 * It connects at the first command.
 *
 *   redis()->command('SET', 'key', 'value');
 *   redis()->command('GET', 'key');
 */
class Client
{
    /** @var resource|null */
    private $socket = null;

    public function __construct(
        private readonly string $host = '127.0.0.1',
        private readonly int $port = 6379,
        #[\SensitiveParameter]
        private readonly string $password = '',
        private readonly string $username = '',
        private readonly int $database = 0,
        private readonly string $prefix = '',
        private readonly float $timeout = 5.0,
    ) {
    }

    /**
     * What every key of this application starts with.
     */
    public function prefix(): string
    {
        return $this->prefix;
    }

    /**
     * Arguments are sent as they are, any bytes included, so a value can never
     * turn into another command. Keys are not prefixed here.
     *
     * @return mixed a string, an int, null, or a list of these
     */
    public function command(string|int ...$arguments): mixed
    {
        // A server closes connections left idle; a long-running worker notices here.
        if ($this->socket !== null && feof($this->socket)) {
            $this->disconnect();
        }

        if ($this->socket === null) {
            $this->connect();
        }

        return $this->send(array_values($arguments));
    }

    /**
     * Run a Lua script: nothing else happens on the server while it runs.
     *
     * @param list<string>     $keys
     * @param list<string|int> $arguments
     */
    public function script(string $lua, array $keys, array $arguments = []): mixed
    {
        return $this->command('EVAL', $lua, count($keys), ...$keys, ...$arguments);
    }

    public function disconnect(): void
    {
        if ($this->socket !== null) {
            fclose($this->socket);
            $this->socket = null;
        }
    }

    private function connect(): void
    {
        $address = str_contains($this->host, '://') ? $this->host : 'tcp://' . $this->host;
        $socket = @stream_socket_client($address . ':' . $this->port, $code, $error, $this->timeout);

        if ($socket === false) {
            throw new RedisException("Could not reach Redis at {$this->host}:{$this->port}: {$error}");
        }

        stream_set_timeout($socket, (int) $this->timeout, (int) (fmod($this->timeout, 1) * 1000000));
        $this->socket = $socket;

        try {
            if ($this->password !== '') {
                $this->send($this->username === '' ? ['AUTH', $this->password] : ['AUTH', $this->username, $this->password]);
            }

            if ($this->database !== 0) {
                $this->send(['SELECT', $this->database]);
            }
        } catch (RedisException $e) {
            $this->disconnect();

            throw $e;
        }
    }

    /**
     * @param list<string|int> $arguments
     */
    private function send(array $arguments): mixed
    {
        $message = '*' . count($arguments) . "\r\n";

        foreach ($arguments as $argument) {
            $argument = (string) $argument;
            $message .= '$' . strlen($argument) . "\r\n" . $argument . "\r\n";
        }

        for ($sent = 0, $length = strlen($message); $sent < $length; $sent += $written) {
            $written = $this->socket === null ? false : @fwrite($this->socket, substr($message, $sent));

            if ($written === false || $written === 0) {
                $this->fail();
            }
        }

        $reply = $this->read();

        // Thrown only now, with the whole reply read, so the next one lines up.
        if ($reply instanceof RedisException) {
            throw $reply;
        }

        return $reply;
    }

    private function read(): mixed
    {
        $line = $this->socket === null ? false : fgets($this->socket);

        if ($line === false || !str_ends_with($line, "\r\n")) {
            $this->fail();
        }

        $type = $line[0];
        $value = substr($line, 1, -2);

        if ($type === '+') {
            return $value;
        }

        if ($type === '-') {
            return new RedisException('Redis: ' . $value);
        }

        if ($type === ':') {
            return (int) $value;
        }

        if ($type === '$') {
            return $value === '-1' ? null : substr($this->bytes((int) $value + 2), 0, -2);
        }

        if ($type === '*') {
            if ($value === '-1') {
                return null;
            }

            $items = [];

            for ($i = 0; $i < (int) $value; $i++) {
                $items[] = $this->read();
            }

            return $items;
        }

        $this->fail();
    }

    private function bytes(int $length): string
    {
        $data = '';

        while (strlen($data) < $length) {
            $part = $this->socket === null ? false : fread($this->socket, max(1, $length - strlen($data)));

            if ($part === false || $part === '') {
                $this->fail();
            }

            $data .= $part;
        }

        return $data;
    }

    /**
     * Half a reply may be waiting, so the connection cannot be used again. The
     * command is not repeated: it may already have run.
     */
    private function fail(): never
    {
        $this->disconnect();

        throw new RedisException("The connection to Redis at {$this->host}:{$this->port} broke or timed out.");
    }
}
