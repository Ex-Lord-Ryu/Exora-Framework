<?php

declare(strict_types=1);

namespace Exora\Storage;

use Exora\Core\Application;

/**
 * Resolves the disks from config/filesystems.php. Without that file, "local"
 * (private) and "public" live under storage/app. A disk with "driver" => "s3"
 * is kept in a bucket instead.
 */
class StorageManager
{
    /** @var array<string, Disk> */
    protected array $disks = [];

    public function __construct(protected Application $app)
    {
    }

    public function disk(?string $name = null): Disk
    {
        $name ??= (string) $this->app->config('filesystems.default', 'local');

        return $this->disks[$name] ??= $this->resolve($name);
    }

    protected function resolve(string $name): Disk
    {
        $defaults = [
            'local' => ['root' => $this->app->basePath('storage/app/private')],
            'public' => ['root' => $this->app->basePath('storage/app/public'), 'url' => '/storage'],
        ];
        $config = $this->app->config('filesystems.disks.' . $name, $defaults[$name] ?? null);

        if (is_array($config) && ($config['driver'] ?? '') === 's3') {
            return new S3Disk(
                (string) ($config['key'] ?? ''),
                (string) ($config['secret'] ?? ''),
                (string) ($config['bucket'] ?? ''),
                (string) (($config['region'] ?? '') ?: 'us-east-1'),
                (string) ($config['endpoint'] ?? ''),
                isset($config['path_style']) && $config['path_style'] !== '' ? filter_var($config['path_style'], FILTER_VALIDATE_BOOLEAN) : null,
                isset($config['url']) ? (string) $config['url'] : null,
                (string) ($config['prefix'] ?? ''),
            );
        }

        if (!is_array($config) || !is_string($config['root'] ?? null)) {
            throw new StorageException("Disk [{$name}] is not configured.");
        }

        return new LocalDisk($config['root'], isset($config['url']) ? (string) $config['url'] : null);
    }
}
