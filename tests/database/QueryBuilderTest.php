<?php

declare(strict_types=1);

namespace Exora\Tests\Database;

use Exora\Database\Connection;
use Exora\Database\DatabaseException;
use Exora\Database\DatabaseManager;
use Exora\Database\Query\Builder;
use Exora\Database\Query\Expression;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class QueryBuilderTest extends TestCase
{
    protected Connection $connection;

    protected function setUp(): void
    {
        $this->connection = new Connection(['driver' => 'sqlite', 'database' => ':memory:']);
        $this->connection->statement('create table users (id integer primary key autoincrement, name text not null, email text, age integer, status text default "active", created_at datetime)');
        $this->connection->statement('create table posts (id integer primary key autoincrement, user_id integer not null, title text not null, views integer default 0)');

        $this->connection->table('users')->insert([
            ['name' => 'Alice', 'email' => 'alice@example.test', 'age' => 30, 'status' => 'active', 'created_at' => '2026-01-01 00:00:00'],
            ['name' => 'Bob', 'email' => 'bob@example.test', 'age' => 25, 'status' => 'active', 'created_at' => '2026-01-02 00:00:00'],
            ['name' => 'Carol', 'email' => null, 'age' => 35, 'status' => 'banned', 'created_at' => '2026-01-03 00:00:00'],
        ]);

        $this->connection->table('posts')->insert([
            ['user_id' => 1, 'title' => 'First', 'views' => 10],
            ['user_id' => 1, 'title' => 'Second', 'views' => 5],
            ['user_id' => 2, 'title' => 'Third', 'views' => 20],
        ]);
    }

    public function test_select_all_and_columns(): void
    {
        $rows = $this->connection->table('users')->orderBy('id')->get();
        $this->assertCount(3, $rows);
        $this->assertSame('Alice', $rows[0]['name']);

        $names = $this->connection->table('users')->select(['name'])->orderBy('name')->pluck('name');
        $this->assertSame(['Alice', 'Bob', 'Carol'], $names);

        $pluck = $this->connection->table('users')->orderBy('id')->pluck('name', 'id');
        $this->assertSame([1 => 'Alice', 2 => 'Bob', 3 => 'Carol'], $pluck);
    }

    public function test_where_operators_and_nested_where(): void
    {
        $bob = $this->connection->table('users')->where('age', '<', 30)->first();
        $this->assertNotNull($bob);
        $this->assertSame('Bob', $bob['name']);

        $rows = $this->connection->table('users')
            ->where('status', '=', 'active')
            ->where(function (Builder $q): void {
                $q->where('age', '>', 28)->orWhere('name', 'like', 'B%');
            })
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $rows);
        $this->assertSame('Alice', $rows[0]['name']);
        $this->assertSame('Bob', $rows[1]['name']);
    }

    public function test_where_in_null_between_and_raw(): void
    {
        $this->assertCount(2, $this->connection->table('users')->whereIn('id', [1, 2])->get());
        $this->assertCount(1, $this->connection->table('users')->whereNotIn('id', [1, 2])->get());
        $this->assertCount(1, $this->connection->table('users')->whereNull('email')->get());
        $this->assertCount(2, $this->connection->table('users')->whereNotNull('email')->get());
        $this->assertCount(2, $this->connection->table('users')->whereBetween('age', 25, 30)->get());
        $this->assertCount(1, $this->connection->table('users')->whereRaw('age > ?', [32])->get());
        $this->assertCount(1, $this->connection->table('users')->where('status', 'banned')->orWhere('age', '>', 100)->get());
        $this->assertCount(1, $this->connection->table('users')->whereColumn('age', '>', 'id')->where('age', '>', 30)->get());
    }

    public function test_aggregates_and_exists(): void
    {
        $query = $this->connection->table('users');

        $this->assertSame(3, $query->count());
        $this->assertSame(90, $query->sum('age'));
        $this->assertEqualsWithDelta(30.0, $query->avg('age'), 0.001);
        $this->assertSame(25, $query->min('age'));
        $this->assertSame(35, $query->max('age'));
        $this->assertTrue($this->connection->table('users')->where('name', 'Alice')->exists());
        $this->assertFalse($this->connection->table('users')->where('name', 'Alice')->doesntExist());
    }

    public function test_group_by_having_and_order(): void
    {
        $rows = $this->connection->table('posts')
            ->select(['user_id'])
            ->selectRaw('count(*) as total')
            ->groupBy('user_id')
            ->having(new Expression('count(*)'), '>', 1)
            ->get();

        $this->assertCount(1, $rows);
        $this->assertSame(1, (int) $rows[0]['user_id']);
        $this->assertSame(2, (int) $rows[0]['total']);
    }

    public function test_join(): void
    {
        $rows = $this->connection->table('posts')
            ->select(['posts.title', 'users.name'])
            ->join('users', 'users.id', '=', 'posts.user_id')
            ->orderBy('posts.id')
            ->get();

        $this->assertSame('Alice', $rows[0]['name']);
        $this->assertSame('Third', $rows[2]['title']);
        $this->assertCount(3, $rows);
    }

    public function test_limit_offset_and_pagination(): void
    {
        $rows = $this->connection->table('users')->orderBy('id')->limit(2)->offset(1)->get();
        $this->assertCount(2, $rows);
        $this->assertSame('Bob', $rows[0]['name']);

        $page = $this->connection->table('users')->orderBy('id')->paginate(2, 1);
        $this->assertSame(3, $page->total());
        $this->assertSame(2, $page->lastPage());
        $this->assertTrue($page->hasMorePages());
        $this->assertSame('Alice', $page->items()[0]['name']);

        $page2 = $this->connection->table('users')->orderBy('id')->paginate(2, 2);
        $this->assertCount(1, $page2);
        $this->assertFalse($page2->hasMorePages());
    }

    public function test_insert_get_id_update_delete_and_increment(): void
    {
        $id = $this->connection->table('users')->insertGetId(['name' => 'Dave', 'age' => 40]);
        $this->assertSame(4, $id);

        $this->assertSame(1, $this->connection->table('users')->where('id', 4)->update(['name' => 'David']));
        $david = $this->connection->table('users')->find(4);
        $this->assertNotNull($david);
        $this->assertSame('David', $david['name']);

        $this->connection->table('posts')->where('user_id', 1)->increment('views', 5);
        $this->assertSame(15, (int) $this->connection->table('posts')->where('id', 1)->value('views'));

        $this->connection->table('posts')->where('user_id', 1)->decrement('views', 3);
        $this->assertSame(12, (int) $this->connection->table('posts')->where('id', 1)->value('views'));

        $deleted = $this->connection->table('users')->where('id', 4)->delete();
        $this->assertSame(1, $deleted);
        $this->assertNull($this->connection->table('users')->find(4));
    }

    public function test_update_with_expression_and_delete_without_where(): void
    {
        $this->connection->table('posts')->where('id', 1)->update(['views' => new Expression('views + 100')]);
        $this->assertSame(110, (int) $this->connection->table('posts')->where('id', 1)->value('views'));

        $this->assertSame(3, $this->connection->table('posts')->delete());
        $this->assertSame(0, $this->connection->table('posts')->count());
    }

    public function test_transaction_commit_and_rollback(): void
    {
        $this->connection->transaction(function (Connection $db): void {
            $db->table('users')->insert(['name' => 'TxUser', 'age' => 1]);
        });
        $this->assertSame(4, $this->connection->table('users')->count());

        $caught = null;

        try {
            $this->connection->transaction(function (Connection $db): void {
                $db->table('users')->insert(['name' => 'RolledBack', 'age' => 2]);
                throw new \RuntimeException('boom');
            });
        } catch (\RuntimeException $e) {
            $caught = $e;
        }

        $this->assertInstanceOf(\RuntimeException::class, $caught);
        $this->assertSame(4, $this->connection->table('users')->count());
        $this->assertSame(0, $this->connection->transactionLevel());
    }

    public function test_nested_transactions_use_savepoints(): void
    {
        $this->connection->beginTransaction();

        try {
            $this->connection->transaction(function (Connection $db): void {
                $db->table('users')->insert(['name' => 'Inner', 'age' => 3]);
                throw new \RuntimeException('inner fail');
            });
        } catch (\RuntimeException) {
            // inner rolled back to savepoint
        }

        $this->connection->commit();
        $this->assertSame(3, $this->connection->table('users')->count());
    }

    public function test_cursor_and_chunk(): void
    {
        $names = [];

        foreach ($this->connection->table('users')->orderBy('id')->cursor() as $row) {
            $names[] = $row['name'];
        }
        $this->assertSame(['Alice', 'Bob', 'Carol'], $names);

        $chunks = [];
        $this->connection->table('users')->orderBy('id')->chunk(2, function (array $rows) use (&$chunks): void {
            $chunks[] = count($rows);
        });
        $this->assertSame([2, 1], $chunks);
    }

    public function test_raw_column_names_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->connection->table('users')->where('name = "x" or 1=1', '=', 'y');
    }

    public function test_invalid_operator_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->connection->table('users')->where('name', '; drop table users', 'x');
    }

    public function test_allow_columns_whitelist(): void
    {
        $query = $this->connection->table('users')->allowColumns(['name', 'age']);
        $this->assertCount(1, $query->where('name', 'Alice')->get());

        $this->expectException(InvalidArgumentException::class);
        $query->orderBy('email');
    }

    public function test_expression_in_select_and_order_by_rejects_bad_direction(): void
    {
        $row = $this->connection->table('users')->select([new Expression('count(*) as total')])->first();
        $this->assertNotNull($row);
        $this->assertSame(3, (int) $row['total']);

        $this->expectException(InvalidArgumentException::class);
        $this->connection->table('users')->orderBy('name', 'sideways');
    }

    public function test_database_manager_resolves_connections_and_missing_config(): void
    {
        $manager = new DatabaseManager([
            'default' => 'sqlite',
            'connections' => [
                'sqlite' => ['driver' => 'sqlite', 'database' => ':memory:'],
            ],
        ]);

        $connection = $manager->connection();
        $this->assertSame('sqlite', $connection->getDriverName());
        $this->assertSame($connection, $manager->connection('sqlite'));

        $this->expectException(DatabaseException::class);
        $manager->connection('missing');
    }

    public function test_query_log_records_statements(): void
    {
        $this->connection->enableQueryLog();
        $this->connection->table('users')->where('id', 1)->get();
        $log = $this->connection->getQueryLog();

        $this->assertCount(1, $log);
        $this->assertStringContainsString('select * from "users"', $log[0]['sql']);
        $this->assertSame([1], $log[0]['bindings']);
    }

    public function test_mysql_grammar_compiles_expected_sql(): void
    {
        $connection = new Connection(['driver' => 'mysql', 'database' => 'test']);
        $grammar = new \Exora\Database\Query\MySqlGrammar();
        $builder = new Builder($connection, $grammar, 'users');

        $builder->where('status', '=', 'active')->orderByDesc('id')->limit(10)->offset(5);

        $this->assertSame(
            'select * from `users` where `status` = ? order by `id` desc limit 10 offset 5',
            $builder->toSql(),
        );
    }
}
