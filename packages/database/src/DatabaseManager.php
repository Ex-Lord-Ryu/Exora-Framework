<?php

declare(strict_types=1);

namespace Exora\Database;

use Exora\Core\Container\Container;

class DatabaseManager
{
    /** @var array<string, Connection> */
    protected array $connections = [];

    /** @var array<string, mixed> */
    protected array $config;

    /** @var array<string, callable(self, string, array<string, mixed>): Connection> */
    protected array $extensions = [];

    /**
     * @param array<string, mixed> $config the "database" config array
     */
    public function __construct(array $config = [])
    {
        $this->config = $config;
    }

    public static function fromContainer(Container $app): self
    {
        $config = $app->make('config')->get('database', []);

        return new self(is_array($config) ? $config : []);
    }

    public function connection(?string $name = null): Connection
    {
        $name ??= $this->getDefaultConnection();

        if (isset($this->connections[$name])) {
            return $this->connections[$name];
        }

        $config = $this->getConnectionConfig($name);

        if (isset($this->extensions[$config['driver'] ?? ''])) {
            $factory = $this->extensions[$config['driver']];
            $connection = $factory($this, $name, $config);
        } else {
            $connection = new Connection($config, $name);
        }

        return $this->connections[$name] = $connection;
    }

    /**
     * @return array<string, mixed>
     */
    public function getConnectionConfig(string $name): array
    {
        $connections = $this->config['connections'] ?? [];
        $config = is_array($connections) ? ($connections[$name] ?? null) : null;

        if (!is_array($config)) {
            throw new DatabaseException("Database connection [{$name}] is not configured.");
        }

        return $config;
    }

    public function getDefaultConnection(): string
    {
        return (string) ($this->config['default'] ?? 'sqlite');
    }

    public function setDefaultConnection(string $name): void
    {
        $this->config['default'] = $name;
    }

    /**
     * Register a custom driver creator.
     *
     * @param callable(self, string, array<string, mixed>): Connection $factory
     */
    public function extend(string $driver, callable $factory): void
    {
        $this->extensions[$driver] = $factory;
    }

    public function purge(?string $name = null): void
    {
        if ($name === null) {
            foreach ($this->connections as $connection) {
                $connection->disconnect();
            }

            $this->connections = [];

            return;
        }

        if (isset($this->connections[$name])) {
            $this->connections[$name]->disconnect();
            unset($this->connections[$name]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function getConfig(): array
    {
        return $this->config;
    }
}
