<?php

declare(strict_types=1);

namespace Exora\Storage;

use Exora\Core\Application;

/**
 * Resolves the disks from config/filesystems.php. Without that file, "local"
 * (private) and "public" live under storage/app.
 */
class StorageManager
{
    /** @var array<string, LocalDisk> */
    protected array $disks = [];

    public function __construct(protected Application $app)
    {
    }

    public function disk(?string $name = null): LocalDisk
    {
        $name ??= (string) $this->app->config('filesystems.default', 'local');

        return $this->disks[$name] ??= $this->resolve($name);
    }

    protected function resolve(string $name): LocalDisk
    {
        $defaults = [
            'local' => ['root' => $this->app->basePath('storage/app/private')],
            'public' => ['root' => $this->app->basePath('storage/app/public'), 'url' => '/storage'],
        ];
        $config = $this->app->config('filesystems.disks.' . $name, $defaults[$name] ?? null);

        if (!is_array($config) || !is_string($config['root'] ?? null)) {
            throw new StorageException("Disk [{$name}] is not configured.");
        }

        return new LocalDisk($config['root'], isset($config['url']) ? (string) $config['url'] : null);
    }
}
