<?php

declare(strict_types=1);

namespace Exora\Tests\Database;

/**
 * The same commands on MySQL. Skipped unless EXORA_TEST_MYSQL is set.
 */
class MigrateCommandsMysqlTest extends MigrateCommandsTest
{
    protected function connectionConfig(): array
    {
        $config = json_decode((string) getenv('EXORA_TEST_MYSQL'), true);

        if (!is_array($config)) {
            $this->markTestSkipped('EXORA_TEST_MYSQL is not set.');
        }

        return ['driver' => 'mysql'] + $config;
    }
}
