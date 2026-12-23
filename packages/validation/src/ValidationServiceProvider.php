<?php

declare(strict_types=1);

namespace Exora\Validation;

use Exora\Core\Application;
use Exora\Core\ServiceProvider;
use Exora\Database\DatabaseManager;

class ValidationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Factory::class, function (Application $app): Factory {
            $db = null;

            if ($app->has(DatabaseManager::class)) {
                $manager = $app->make(DatabaseManager::class);

                if ($manager instanceof DatabaseManager) {
                    $db = $manager;
                }
            }

            return new Factory($db, (string) $app->config('app.locale', 'en'));
        });

        $this->app->singleton('validator', function (Application $app): \Closure {
            return function (array $data, array $rules, array $messages = [], array $attributes = []) use ($app): array {
                $factory = $app->make(Factory::class);

                if (!$factory instanceof Factory) {
                    throw new \RuntimeException('Validation factory is not available.');
                }

                return $factory->make($data, $rules, $messages, $attributes)->validated();
            };
        });
    }
}
