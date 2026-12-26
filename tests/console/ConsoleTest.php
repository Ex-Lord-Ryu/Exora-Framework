<?php

declare(strict_types=1);

namespace Exora\Tests\Console;

use Exora\Console\Application;
use Exora\Console\Command;
use Exora\Console\Commands\DbTableCommand;
use Exora\Console\Commands\MakeControllerCommand;
use Exora\Console\Commands\MakeMigrationCommand;
use Exora\Console\Commands\MakeModelCommand;
use Exora\Console\Commands\MakeSeederCommand;
use Exora\Console\Commands\MigrateCommand;
use Exora\Console\Commands\MigrateRollbackCommand;
use Exora\Console\Commands\MigrateStatusCommand;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Application as CoreApplication;
use Exora\Database\DatabaseManager;
use Exora\Database\DatabaseServiceProvider;
use PHPUnit\Framework\TestCase;

class EchoCommand extends Command
{
    protected string $name = 'echo';

    protected string $description = 'Echo arguments';

    protected array $aliases = ['say'];

    public function handle(Input $input, Output $output): int
    {
        $output->writeln('args:' . implode(',', $input->arguments()));
        $output->writeln('name:' . (string) $input->option('name', 'none'));

        return (int) $input->option('code', 0);
    }
}

class ConsoleTest extends TestCase
{
    protected string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/exora-console-' . uniqid();
        mkdir($this->base, 0775, true);

        $app = new CoreApplication($this->base);
        $app->instance('config', new \Exora\Core\Config\Repository([
            'app' => ['env' => 'testing', 'debug' => true],
            'database' => [
                'default' => 'test',
                'connections' => ['test' => ['driver' => 'sqlite', 'database' => ':memory:']],
            ],
        ]));
        $app->instance('log', new \Exora\Core\Log\LogManager($app));
        $app->registerProviders(DatabaseServiceProvider::class);
        $app->bootstrap();
    }

    protected function tearDown(): void
    {
        CoreApplication::setInstance(null);
        $this->removeDirectory($this->base);
    }

    protected function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $dir . '/' . $item;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }

        rmdir($dir);
    }

    /**
     * @param list<string> $argv
     * @return array{0: int, 1: string}
     */
    protected function runConsole(array $argv): array
    {
        $app = new Application('Exora', 'test');
        $app->add(new EchoCommand());
        $app->add(new MakeModelCommand());
        $app->add(new MakeControllerCommand());
        $app->add(new MakeMigrationCommand());
        $app->add(new MakeSeederCommand());
        $app->add(new MigrateCommand());
        $app->add(new MigrateRollbackCommand());
        $app->add(new MigrateStatusCommand());
        $app->add(new DbTableCommand());

        $stream = fopen('php://memory', 'r+b');

        if ($stream === false) {
            throw new \RuntimeException('Unable to open memory stream.');
        }

        $output = new Output($stream);
        /** @var list<string> $arguments */
        $arguments = ['exora', ...$argv];
        $code = $app->run($arguments, $output);

        rewind($stream);
        $text = (string) stream_get_contents($stream);
        fclose($stream);

        return [$code, $text];
    }

    public function test_dotted_rows_follow_the_terminal_width(): void
    {
        foreach ([60, 120] as $columns) {
            putenv("COLUMNS={$columns}");
            $stream = fopen('php://memory', 'r+b');
            $this->assertNotFalse($stream);
            $output = new \Exora\Console\Output($stream);
            $output->success('Model created: app/Models/Post.php.');
            $output->task(str_repeat('a', 150), 0.012);
            rewind($stream);
            $lines = explode("\n", rtrim(str_replace("\r", '', (string) stream_get_contents($stream))));
            putenv('COLUMNS');

            $this->assertSame($columns - 2, mb_strlen($lines[0]), $lines[0]);
            $this->assertStringContainsString('Post.php ...', $lines[0]);
            // Too long for one line: the name, then the dots under it.
            $this->assertCount(3, $lines);
            $this->assertSame(mb_strlen($lines[0]), mb_strlen($lines[2]));
        }
    }

    public function test_list_and_dispatch_and_alias_and_options(): void
    {
        [$code, $out] = $this->runConsole(['list']);
        $this->assertSame(0, $code);
        $this->assertStringContainsString('make:model', $out);
        $this->assertStringContainsString('migrate:rollback', $out);

        [$code, $out] = $this->runConsole(['echo', 'one', 'two', '--name=exora']);
        $this->assertSame(0, $code);
        $this->assertStringContainsString('args:one,two', $out);
        $this->assertStringContainsString('name:exora', $out);

        [$code, $out] = $this->runConsole(['say', 'hi', '--code=3']);
        $this->assertSame(3, $code);
        $this->assertStringContainsString('args:hi', $out);

        [$code, $out] = $this->runConsole(['does-not-exist']);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('not defined', $out);
    }

    public function test_make_model_controller_migration_seeder(): void
    {
        [$code, $out] = $this->runConsole(['make:model', 'Product']);
        $this->assertSame(0, $code, $out);
        $modelPath = $this->base . '/app/Models/Product.php';
        $this->assertFileExists($modelPath);
        $content = (string) file_get_contents($modelPath);
        $this->assertStringContainsString('class Product extends Model', $content);
        $this->assertStringContainsString("protected string \$table = 'products';", $content);
        $this->assertStringContainsString('namespace App\\Models;', $content);

        [$code, $out] = $this->runConsole(['make:model', 'Product']);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('already exists', $out);

        [$code, $out] = $this->runConsole(['make:controller', 'Admin/User']);
        $this->assertSame(0, $code, $out);
        $controllerPath = $this->base . '/app/Http/Controllers/Admin/UserController.php';
        $this->assertFileExists($controllerPath);
        $this->assertStringContainsString('class UserController', (string) file_get_contents($controllerPath));
        $this->assertStringContainsString('namespace App\\Http\\Controllers\\Admin;', (string) file_get_contents($controllerPath));

        [$code, $out] = $this->runConsole(['make:migration', 'create_products_table', '--create=products']);
        $this->assertSame(0, $code, $out);
        $files = glob($this->base . '/database/migrations/*_create_products_table.php') ?: [];
        $this->assertCount(1, $files);
        $migrationContent = (string) file_get_contents($files[0]);
        $this->assertStringContainsString("Schema::create('products'", $migrationContent);

        [$code, $out] = $this->runConsole(['make:seeder', 'ProductSeeder']);
        $this->assertSame(0, $code, $out);
        $this->assertFileExists($this->base . '/database/seeders/ProductSeeder.php');
    }

    public function test_generated_artifacts_are_valid_php(): void
    {
        $this->runConsole(['make:model', 'Post']);
        $this->runConsole(['make:controller', 'Post']);
        $this->runConsole(['make:migration', 'create_posts_table', '--create=posts']);
        $this->runConsole(['make:seeder', 'PostSeeder']);

        $files = [
            $this->base . '/app/Models/Post.php',
            $this->base . '/app/Http/Controllers/PostController.php',
            $this->base . '/database/seeders/PostSeeder.php',
        ];

        foreach (glob($this->base . '/database/migrations/*.php') ?: [] as $file) {
            $files[] = $file;
        }

        foreach ($files as $file) {
            $output = [];
            $code = 0;
            exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file) . ' 2>&1', $output, $code);
            $this->assertSame(0, $code, "Lint failed for {$file}: " . implode("\n", $output));
        }
    }

    public function test_migrate_status_rollback_and_db_table_commands(): void
    {
        $this->runConsole(['make:migration', 'create_users_table', '--create=users']);

        [$code, $out] = $this->runConsole(['migrate:status']);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('create_users_table', $out);
        $this->assertMatchesRegularExpression('/create_users_table \.{3,} (BELUM|PENDING)/', $out);

        [$code, $out] = $this->runConsole(['migrate']);
        $this->assertSame(0, $code, $out);
        $this->assertMatchesRegularExpression('/_create_\w+ \.{3,} \d+ms (SELESAI|DONE)/', $out);

        [$code, $out] = $this->runConsole(['migrate']);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('Nothing to migrate', $out);

        [$code, $out] = $this->runConsole(['migrate:status']);
        $this->assertMatchesRegularExpression('/create_users_table \.{3,} \[1\] (SUDAH|RAN)/', $out);

        [$code, $out] = $this->runConsole(['db:table', 'users']);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('id', $out);
        $this->assertStringContainsString('created_at', $out);

        [$code, $out] = $this->runConsole(['migrate:rollback']);
        $this->assertSame(0, $code, $out);
        $this->assertMatchesRegularExpression('/_create_\w+ \.{3,} \d+ms (SELESAI|DONE)/', $out);
    }

    public function test_migrate_runs_all_committed_example_migrations(): void
    {
        mkdir($this->base . '/database/migrations', 0775, true);

        file_put_contents($this->base . '/database/migrations/2026_01_01_000001_create_a.php', <<<'PHP'
<?php
use Exora\Database\Migrations\Migration;
use Exora\Database\Schema;
use Exora\Database\Schema\Blueprint;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('a', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('a');
    }
};
PHP);

        $this->runConsole(['migrate']);
        $manager = CoreApplication::getInstance()?->make(DatabaseManager::class);
        $this->assertInstanceOf(DatabaseManager::class, $manager);
        $this->assertTrue($manager->connection()->getSchemaBuilder()->hasTable('a'));
        $this->assertTrue($manager->connection()->getSchemaBuilder()->hasTable('migrations'));
    }
}
