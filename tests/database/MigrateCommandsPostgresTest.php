<?php

declare(strict_types=1);

namespace Exora\Tests\Database;

/**
 * The same commands on PostgreSQL. Skipped unless EXORA_TEST_PGSQL is set.
 */
class MigrateCommandsPostgresTest extends MigrateCommandsTest
{
    protected function connectionConfig(): array
    {
        $config = json_decode((string) getenv('EXORA_TEST_PGSQL'), true);

        if (!is_array($config)) {
            $this->markTestSkipped('EXORA_TEST_PGSQL is not set.');
        }

        return ['driver' => 'pgsql'] + $config;
    }
}
