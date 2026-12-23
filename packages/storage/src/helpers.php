<?php

declare(strict_types=1);

use Exora\Core\Application;
use Exora\Storage\LocalDisk;
use Exora\Storage\StorageManager;

if (!function_exists('storage')) {
    /**
     * A storage disk; the default one when no name is given.
     */
    function storage(?string $disk = null): LocalDisk
    {
        $app = Application::getInstance();
        $manager = $app !== null && $app->has(StorageManager::class) ? $app->make(StorageManager::class) : null;

        if (!$manager instanceof StorageManager) {
            throw new RuntimeException('Storage is not available. Register StorageServiceProvider.');
        }

        return $manager->disk($disk);
    }
}
