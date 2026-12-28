<?php

declare(strict_types=1);

namespace Exora\Tests\Database;

use Exora\Console\Command;
use Exora\Console\Commands\DbTableCommand;
use Exora\Console\Commands\DbWipeCommand;
use Exora\Console\Commands\MigrateCommand;
use Exora\Console\Commands\MigrateFreshCommand;
use Exora\Console\Commands\MigrateRefreshCommand;
use Exora\Console\Commands\MigrateResetCommand;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Application;
use Exora\Core\DefaultProviders;
use Exora\Database\DatabaseManager;
use PHPUnit\Framework\TestCase;

/**
 * migrate and its relatives, on SQLite. The MySQL and PostgreSQL classes below
 * run the same tests.
 */
class MigrateCommandsTest extends TestCase
{
    private string $base;

    private DatabaseManager $db;

    private string $env = 'testing';

    /**
     * @return array<string, mixed>
     */
    protected function connectionConfig(): array
    {
        return ['driver' => 'sqlite', 'database' => ':memory:'];
    }

    protected function setUp(): void
    {
        $connection = $this->connectionConfig();
        $this->base = sys_get_temp_dir() . '/exora-migrate-' . bin2hex(random_bytes(6));
        mkdir($this->base . '/config', 0777, true);
        mkdir($this->base . '/database/migrations', 0777, true);
        file_put_contents($this->base . '/config/database.php', "<?php\n\nreturn ['default' => 'main', 'connections' => ['main' => " . var_export($connection, true) . "]];\n");
        $this->migration('2026_01_01_000000_create_owners', 'owners', '$table->id(); $table->string("name")->unique();');
        $this->migration('2026_01_02_000000_create_cars', 'cars', '$table->id(); $table->foreignId("owner_id")->constrained("owners"); $table->string("plate", 20)->nullable();');
        $this->boot();
        $this->db->connection()->getSchemaBuilder()->dropAllTables();
    }

    protected function tearDown(): void
    {
        // Nothing was made when the test was skipped.
        if (!isset($this->base)) {
            return;
        }

        if (isset($this->db)) {
            $this->db->connection()->getSchemaBuilder()->dropAllTables();
        }

        foreach (['/database/migrations/*.php', '/config/*.php'] as $pattern) {
            array_map('unlink', glob($this->base . $pattern) ?: []);
        }

        foreach (['/database/migrations', '/database', '/config', ''] as $directory) {
            @rmdir($this->base . $directory);
        }
    }

    public function test_fresh_drops_everything_and_seeds(): void
    {
        $this->call(new MigrateCommand());
        $connection = $this->db->connection();
        $connection->table('owners')->insert(['name' => 'Budi']);
        $connection->table('cars')->insert(['owner_id' => $connection->table('owners')->value('id')]);
        $connection->statement('create table left_over (id integer)');

        $seeder = 'FreshSeeder' . bin2hex(random_bytes(4));
        eval("class {$seeder} extends \\Exora\\Database\\Seeder { public function run(): void { \\Exora\\Database\\DB::table('owners')->insert(['name' => 'Seeded']); } }");
        [$code, $output] = $this->call(new MigrateFreshCommand(), "--seeder=\\{$seeder}");

        $this->assertSame(0, $code, $output);
        $schema = $connection->getSchemaBuilder();
        $this->assertFalse($schema->hasTable('left_over'));
        $this->assertSame(['Seeded'], array_column($connection->table('owners')->get(), 'name'));
        $this->assertSame(0, $connection->table('cars')->count());
    }

    public function test_reset_refresh_wipe_and_pretend(): void
    {
        $schema = $this->db->connection()->getSchemaBuilder();

        [, $output] = $this->call(new MigrateCommand(), '--pretend');
        $this->assertStringContainsString('create table', strtolower($output));
        $this->assertSame([], $schema->getTables());

        $this->call(new MigrateCommand());
        $this->call(new MigrateRefreshCommand());
        $this->assertTrue($schema->hasTable('cars'));

        $this->call(new MigrateResetCommand());
        $this->assertFalse($schema->hasTable('owners'));

        $this->call(new MigrateCommand());
        $this->call(new DbWipeCommand());
        $this->assertSame([], $schema->getTables());
    }

    public function test_table_details(): void
    {
        $this->call(new MigrateCommand());
        $schema = $this->db->connection()->getSchemaBuilder();

        $this->assertSame(['id', 'owner_id', 'plate'], array_column($schema->getColumns('cars'), 'name'));
        $this->assertSame([false, false, true], array_column($schema->getColumns('cars'), 'nullable'));
        $this->assertContains(['name'], array_column($schema->getIndexes('owners'), 'columns'));
        $this->assertSame([['column' => 'owner_id', 'on' => 'owners', 'references' => 'id']], $schema->getForeignKeys('cars'));
        $this->assertStringContainsString('owners.id', $this->call(new DbTableCommand(), 'cars')[1]);
    }

    public function test_production_needs_force(): void
    {
        $this->call(new MigrateCommand());
        $this->env = 'production';
        $this->boot();
        $this->db->connection()->getSchemaBuilder()->dropAllTables();
        $this->db->connection()->statement('create table keep_me (id integer)');

        foreach ([new MigrateFreshCommand(), new DbWipeCommand(), new MigrateResetCommand(), new MigrateRefreshCommand()] as $command) {
            $this->assertSame(1, $this->call($command)[0], $command::class);
        }

        $this->assertSame(1, $this->call(new MigrateCommand(), '--seed')[0]);
        $this->assertTrue($this->db->connection()->getSchemaBuilder()->hasTable('keep_me'));
        $this->assertSame(0, $this->call(new DbWipeCommand(), '--force')[0]);
    }

    private function migration(string $file, string $table, string $columns): void
    {
        file_put_contents($this->base . "/database/migrations/{$file}.php", "<?php\n\nreturn new class () extends \\Exora\\Database\\Migrations\\Migration {\n"
            . "    public function up(): void { \\Exora\\Database\\Schema::create('{$table}', function (\\Exora\\Database\\Schema\\Blueprint \$table): void { {$columns} }); }\n"
            . "    public function down(): void { \\Exora\\Database\\Schema::dropIfExists('{$table}'); }\n};\n");
    }

    private function boot(): void
    {
        file_put_contents($this->base . '/config/app.php', "<?php\n\nreturn ['env' => '{$this->env}', 'strict' => false];\n");
        $app = new Application($this->base);
        $app->registerProviders(DefaultProviders::all());
        $app->bootstrap();
        $db = $app->make(DatabaseManager::class);
        $this->assertInstanceOf(DatabaseManager::class, $db);
        // In-memory SQLite lives as long as its manager.
        $this->db = $db;
    }

    /**
     * @return array{int, string}
     */
    private function call(Command $command, string ...$arguments): array
    {
        $stream = fopen('php://memory', 'r+b');
        $this->assertNotFalse($stream);
        $code = $command->handle(new Input(array_values(['exora', ...$arguments])), new Output($stream));
        rewind($stream);

        return [$code, (string) stream_get_contents($stream)];
    }
}
