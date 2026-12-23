<?php

declare(strict_types=1);

namespace Exora\Tests\Auth;

/**
 * The same account pages on PostgreSQL. Skipped unless EXORA_TEST_PGSQL is set.
 */
class SkeletonPgsqlAuthTest extends SkeletonAuthTest
{
    protected function databaseEnv(): string
    {
        $config = json_decode((string) getenv('EXORA_TEST_PGSQL'), true);

        if (!is_array($config)) {
            $this->markTestSkipped('EXORA_TEST_PGSQL is not set.');
        }

        return "DB_CONNECTION=pgsql\nDB_HOST={$config['host']}\nDB_PORT={$config['port']}\n"
            . "DB_DATABASE={$config['database']}\nDB_USERNAME={$config['username']}\nDB_PASSWORD={$config['password']}\n";
    }
}
