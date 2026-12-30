<?php

declare(strict_types=1);

namespace Exora\Tests\Database;

use Exora\Database\Connection;
use Exora\Database\Schema\Blueprint;
use PHPUnit\Framework\TestCase;

/** SC-01 to SC-03 of the 1.11.0 audit, on SQLite. */
class SchemaEdgeCaseTest extends TestCase
{
    private Connection $db;

    protected function setUp(): void
    {
        $this->db = new Connection(['driver' => 'sqlite', 'database' => ':memory:']);
    }

    public function testAPrimaryKeySqliteCannotAddIsReportedNotIgnored(): void
    {
        $schema = $this->db->getSchemaBuilder();
        $schema->create('t', function (Blueprint $t): void {
            $t->integer('a');
        });

        $this->expectExceptionMessage('primary key');
        $schema->table('t', function (Blueprint $t): void {
            $t->primary('a');
        });
    }

    public function testAnAutoIncrementIntegerNumbersTheRows(): void
    {
        $this->db->getSchemaBuilder()->create('t', function (Blueprint $t): void {
            $t->integer('code')->autoIncrement();
            $t->string('name');
        });
        $this->db->insert("insert into t (name) values ('x')");

        self::assertSame(1, (int) ($this->db->selectOne('select code from t')['code'] ?? 0));
    }

    public function testAColumnWithAnIndexCanBeDropped(): void
    {
        $schema = $this->db->getSchemaBuilder();
        $schema->create('t', function (Blueprint $t): void {
            $t->id();
            $t->string('code')->index();
            $t->string('slug')->unique();
            $t->string('name')->index();
        });

        $schema->table('t', function (Blueprint $t): void {
            $t->dropIndex(['code']);
            $t->dropColumn('code', 'slug');
        });

        self::assertFalse($schema->hasColumn('t', 'code'));
        self::assertFalse($schema->hasColumn('t', 'slug'));
        self::assertCount(1, array_filter($schema->getIndexes('t'), static fn (array $i): bool => $i['columns'] === ['name']));
    }
}
