<?php

declare(strict_types=1);

namespace Exora\Tests\Database;

use Exora\Database\Connection;
use Exora\Database\Migrations\MigrationException;
use Exora\Database\Migrations\Migrator;
use Exora\Database\Schema\Blueprint;
use Exora\Database\Schema\Builder as SchemaBuilder;
use PHPUnit\Framework\TestCase;

class SchemaAndMigrationTest extends TestCase
{
    protected Connection $connection;

    protected function setUp(): void
    {
        $this->connection = new Connection(['driver' => 'sqlite', 'database' => ':memory:']);
    }

    public function test_create_table_with_columns_indexes_and_foreign_keys(): void
    {
        $schema = new SchemaBuilder($this->connection);

        $schema->create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->string('email')->unique();
            $table->string('status')->default('active');
            $table->integer('age')->nullable();
            $table->boolean('is_admin')->default(false);
            $table->decimal('balance', 10, 2)->default(0);
            $table->text('bio')->nullable();
            $table->json('meta')->nullable();
            $table->enum('role', ['user', 'admin'])->default('user');
            $table->timestamps();
        });

        $schema->create('posts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->boolean('published')->default(false);
            $table->softDeletes();
        });

        $this->assertTrue($schema->hasTable('users'));
        $this->assertTrue($schema->hasTable('posts'));
        $this->assertFalse($schema->hasTable('missing'));

        $columns = $schema->getColumnListing('users');
        $this->assertContains('id', $columns);
        $this->assertContains('email', $columns);
        $this->assertContains('created_at', $columns);

        $this->connection->table('users')->insert(['name' => 'Alice', 'email' => 'a@test.test']);
        $row = $this->connection->table('users')->where('email', 'a@test.test')->first();
        $this->assertNotNull($row);
        $this->assertSame('active', $row['status']);
        $this->assertSame('user', $row['role']);

        // unique constraint
        try {
            $this->connection->table('users')->insert(['name' => 'Bob', 'email' => 'a@test.test']);
            $this->fail('Expected unique constraint violation');
        } catch (\PDOException) {
            $this->addToAssertionCount(1);
        }

        // foreign key cascade
        $userId = $row['id'];
        $this->connection->table('posts')->insert(['user_id' => $userId, 'title' => 'Hello']);
        $this->connection->table('users')->where('id', $userId)->delete();
        $this->assertSame(0, $this->connection->table('posts')->count());
    }

    public function test_alter_table_add_rename_and_drop_column(): void
    {
        $schema = new SchemaBuilder($this->connection);

        $schema->create('items', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });

        $schema->table('items', function (Blueprint $table): void {
            $table->integer('price')->default(0);
            $table->string('sku')->nullable();
            $table->index('sku');
        });

        $this->assertTrue($schema->hasColumn('items', 'price'));
        $this->assertTrue($schema->hasColumn('items', 'sku'));

        $schema->table('items', function (Blueprint $table): void {
            $table->renameColumn('name', 'title');
            $table->dropColumn('price');
        });

        $this->assertTrue($schema->hasColumn('items', 'title'));
        $this->assertFalse($schema->hasColumn('items', 'price'));
    }

    public function test_drop_rename_and_create_if_not_exists(): void
    {
        $schema = new SchemaBuilder($this->connection);

        $schema->createIfNotExists('things', function (Blueprint $table): void {
            $table->id();
        });
        $schema->createIfNotExists('things', function (Blueprint $table): void {
            $table->id();
        });
        $this->assertTrue($schema->hasTable('things'));

        $schema->rename('things', 'stuff');
        $this->assertFalse($schema->hasTable('things'));
        $this->assertTrue($schema->hasTable('stuff'));

        $schema->drop('stuff');
        $this->assertFalse($schema->hasTable('stuff'));

        $schema->dropIfExists('stuff');
        $this->assertFalse($schema->hasTable('stuff'));
    }

    public function test_migrator_runs_rolls_back_and_reports_status(): void
    {
        $dir = sys_get_temp_dir() . '/exora-migrations-' . uniqid();
        mkdir($dir, 0775, true);

        file_put_contents($dir . '/2026_01_01_000001_create_users.php', <<<'PHP'
<?php
use Exora\Database\Migrations\Migration;
use Exora\Database\Schema;
use Exora\Database\Schema\Blueprint;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
PHP);

        file_put_contents($dir . '/2026_01_01_000002_create_posts.php', <<<'PHP'
<?php
use Exora\Database\Migrations\Migration;
use Exora\Database\Schema;
use Exora\Database\Schema\Blueprint;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('posts', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('posts');
    }
};
PHP);

        \Exora\Database\Schema::setManager(new \Exora\Database\DatabaseManager([
            'default' => 'default',
            'connections' => ['default' => ['driver' => 'sqlite', 'database' => ':memory:']],
        ]));
        // Use the same in-memory connection via a shared PDO: easier to inject through manager connections.
        $manager = new \Exora\Database\DatabaseManager([
            'default' => 'test',
            'connections' => ['test' => ['driver' => 'sqlite', 'database' => ':memory:']],
        ]);
        \Exora\Database\Schema::setManager($manager);
        $connection = $manager->connection();

        $migrator = new Migrator($connection, $dir);

        $status = $migrator->status();
        $this->assertCount(2, $status);
        $this->assertFalse($status[0]['ran']);

        $ran = $migrator->run();
        $this->assertSame(['2026_01_01_000001_create_users', '2026_01_01_000002_create_posts'], $ran);
        $this->assertTrue($connection->getSchemaBuilder()->hasTable('users'));
        $this->assertTrue($connection->getSchemaBuilder()->hasTable('posts'));

        $this->assertSame([], $migrator->run());
        $this->assertSame([], $migrator->pendingMigrations());

        $status = $migrator->status();
        $this->assertTrue($status[0]['ran']);
        $this->assertSame(1, $status[0]['batch']);

        $rolledBack = $migrator->rollback();
        $this->assertSame(['2026_01_01_000002_create_posts', '2026_01_01_000001_create_users'], $rolledBack);
        $this->assertFalse($connection->getSchemaBuilder()->hasTable('users'));
        $this->assertFalse($connection->getSchemaBuilder()->hasTable('posts'));

        unlink($dir . '/2026_01_01_000001_create_users.php');
        unlink($dir . '/2026_01_01_000002_create_posts.php');
        rmdir($dir);
    }

    public function test_migrator_rollback_with_step_and_missing_file(): void
    {
        $dir = sys_get_temp_dir() . '/exora-migrations-' . uniqid();
        mkdir($dir, 0775, true);

        foreach (['001_a', '002_b', '003_c'] as $name) {
            file_put_contents($dir . '/' . $name . '.php', <<<PHP
<?php
use Exora\Database\Migrations\Migration;
use Exora\Database\Schema;
use Exora\Database\Schema\Blueprint;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('t_{$name}', function (Blueprint \$table): void {
            \$table->id();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('t_{$name}');
    }
};
PHP);
        }

        $manager = new \Exora\Database\DatabaseManager([
            'default' => 'test',
            'connections' => ['test' => ['driver' => 'sqlite', 'database' => ':memory:']],
        ]);
        \Exora\Database\Schema::setManager($manager);
        $connection = $manager->connection();

        $migrator = new Migrator($connection, $dir);
        $migrator->run();
        $this->assertCount(3, $migrator->getRan());

        $rolledBack = $migrator->rollback(2);
        $this->assertSame(['003_c', '002_b'], $rolledBack);
        $this->assertCount(1, $migrator->getRan());

        $this->assertSame(['001_a'], $migrator->reset());
        $this->assertCount(0, $migrator->getRan());

        foreach (['001_a', '002_b', '003_c'] as $name) {
            unlink($dir . '/' . $name . '.php');
        }
        rmdir($dir);
    }

    public function test_migrator_throws_for_missing_or_invalid_migration(): void
    {
        $dir = sys_get_temp_dir() . '/exora-migrations-' . uniqid();
        mkdir($dir, 0775, true);

        $migrator = new Migrator($this->connection, $dir);

        try {
            $migrator->resolve('does_not_exist');
            $this->fail('Expected exception');
        } catch (MigrationException $e) {
            $this->assertStringContainsString('does not exist', $e->getMessage());
        }

        file_put_contents($dir . '/2026_01_01_000000_invalid.php', '<?php return 42;');
        $this->expectException(MigrationException::class);
        $migrator->resolve('2026_01_01_000000_invalid');
    }

    public function test_mysql_schema_grammar_compiles_sql(): void
    {
        $connection = new Connection(['driver' => 'mysql', 'database' => 'test']);
        $grammar = $connection->getSchemaGrammar();

        $blueprint = new Blueprint('users', 'create');
        $blueprint->id();
        $blueprint->string('email', 120)->unique();
        $blueprint->integer('age')->nullable()->default(18);
        $blueprint->boolean('active')->default(true);
        $blueprint->foreignId('team_id')->constrained()->cascadeOnDelete();
        $blueprint->timestamps();

        $statements = $grammar->compileCreate($blueprint);

        $this->assertStringContainsString('create table `users`', $statements[0]);
        $this->assertStringContainsString('`id` bigint unsigned not null auto_increment primary key', $statements[0]);
        $this->assertStringContainsString('`email` varchar(120) not null', $statements[0]);
        $this->assertStringContainsString('`age` int null default 18', $statements[0]);
        $this->assertStringContainsString('`active` tinyint(1) not null default 1', $statements[0]);
        $this->assertStringContainsString('foreign key (`team_id`) references `teams` (`id`) on delete cascade', $statements[0]);
        $this->assertStringContainsString('create unique index `users_email_unique` on `users` (`email`)', $statements[1]);
    }
}
