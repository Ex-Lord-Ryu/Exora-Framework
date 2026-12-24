<?php

declare(strict_types=1);

namespace Exora\Core;

/**
 * The framework's own service providers. Applications register this list and
 * add their own, so providers added in later releases need no changes there.
 */
final class DefaultProviders
{
    /**
     * @return list<class-string<ServiceProvider>>
     */
    public static function all(): array
    {
        return [
            \Exora\Database\DatabaseServiceProvider::class,
            \Exora\Redis\RedisServiceProvider::class,
            \Exora\Session\SessionServiceProvider::class,
            \Exora\Validation\ValidationServiceProvider::class,
            \Exora\View\ViewServiceProvider::class,
            \Exora\Auth\AuthServiceProvider::class,
            \Exora\Cache\CacheServiceProvider::class,
            \Exora\Queue\QueueServiceProvider::class,
            \Exora\Scheduler\SchedulerServiceProvider::class,
            \Exora\Ai\AiServiceProvider::class,
            \Exora\Storage\StorageServiceProvider::class,
            \Exora\Mail\MailServiceProvider::class,
        ];
    }
}
