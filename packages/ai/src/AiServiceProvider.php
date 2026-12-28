<?php

declare(strict_types=1);

namespace Exora\Ai;

use Exora\Core\Application;
use Exora\Core\ServiceProvider;

class AiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AiManager::class, function (Application $app): AiManager {
            $config = $app->config('ai', []);

            return new AiManager($app, is_array($config) ? $config : []);
        });

        $this->app->alias(AiManager::class, 'ai');

        // config/ai.php: 'conversations' => 'database'
        if ($this->app instanceof Application && $this->app->config('ai.conversations') === 'database') {
            $this->app->singleton(Conversation\ConversationStore::class, static function (Application $app): Conversation\ConversationStore {
                $manager = $app->make(\Exora\Database\DatabaseManager::class);
                assert($manager instanceof \Exora\Database\DatabaseManager);

                return new Conversation\DatabaseConversationStore($manager->connection());
            });
        }
    }
}
