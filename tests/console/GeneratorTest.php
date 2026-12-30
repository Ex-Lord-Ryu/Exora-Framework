<?php

declare(strict_types=1);

namespace Exora\Tests\Console;

use Exora\Auth\AuthorizationException;
use Exora\Auth\Gate;
use Exora\Auth\User;
use Exora\Console\Command;
use Exora\Console\Commands\AdminCommand;
use Exora\Console\Commands\MakeCommandCommand;
use Exora\Console\Commands\MakeCrudCommand;
use Exora\Console\Commands\MakeFactoryCommand;
use Exora\Console\Commands\MakeMigrationCommand;
use Exora\Console\Commands\MakeModelCommand;
use Exora\Console\Commands\MakePolicyCommand;
use Exora\Console\Commands\MakeRequestCommand;
use Exora\Console\Commands\MakeTestCommand;
use Exora\Console\Input;
use Exora\Console\Kernel;
use Exora\Console\Output;
use Exora\Console\Support\CrudField;
use Exora\Core\Application;
use Exora\Core\DefaultProviders;
use Exora\Database\DB;
use Exora\Database\Factory;
use Exora\Database\Orm\Model;
use Exora\Database\Orm\ModelNotFoundException;
use Exora\Database\Schema;
use Exora\Http\Exception\HttpException;
use Exora\Http\HttpKernel;
use Exora\Http\Request;
use Exora\Http\Router\Router;
use PHPUnit\Framework\TestCase;

/**
 * The generated files are loaded and used, not only compared as text. Each test
 * writes classes with its own names, since a class is loaded once per run.
 */
class GeneratorTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/exora-make-' . bin2hex(random_bytes(6));
        mkdir($this->base . '/config', 0777, true);
        file_put_contents($this->base . '/config/database.php', "<?php\n\nreturn ['default' => 'sqlite', 'connections' => ['sqlite' => ['driver' => 'sqlite', 'database' => ':memory:']]];\n");
        file_put_contents($this->base . '/config/app.php', "<?php\n\nreturn ['env' => 'testing', 'strict' => false];\n");
    }

    protected function tearDown(): void
    {
        Model::setConnectionResolver(null);
        DB::setManager(null);
        Schema::setManager(null);
        Application::setInstance(null);
        $this->delete($this->base);
    }

    public function test_names_are_checked_and_nothing_is_overwritten(): void
    {
        $this->boot();

        foreach (['', '../Evil', 'a b', '1st'] as $name) {
            $this->assertSame(1, $this->make(new MakeRequestCommand(), $name)[0], $name);
        }

        $this->assertSame(0, $this->make(new MakeRequestCommand(), 'Admin/StoreThing')[0]);
        $code = (string) file_get_contents($this->base . '/app/Http/Requests/Admin/StoreThingRequest.php');
        $this->assertStringContainsString('namespace App\\Http\\Requests\\Admin;', $code);
        $this->assertStringNotContainsString('strict_types', $code);
        $this->assertSame(1, $this->make(new MakeRequestCommand(), 'Admin/StoreThingRequest')[0]);
    }

    public function test_a_form_request_is_checked_before_the_action(): void
    {
        $app = $this->boot();
        $this->make(new MakeRequestCommand(), 'StoreNote');
        require $this->base . '/app/Http/Requests/StoreNoteRequest.php';

        $router = new Router();
        $app->instance(Router::class, $router);
        $ran = 0;
        $action = eval('return function (\\App\\Http\\Requests\\StoreNoteRequest $form) use (&$ran) { $ran++; return ["got" => $form->validated()]; };');
        $router->post('/notes', $action);
        $kernel = new HttpKernel($app, $router);
        $json = ['HTTP_ACCEPT' => 'application/json'];

        $response = $kernel->handle(Request::create('/notes', 'POST', ['name' => 'Buy milk', 'admin' => '1'], [], [], $json));
        $this->assertSame('{"got":{"name":"Buy milk"}}', (string) $response->getBody());

        $response = $kernel->handle(Request::create('/notes', 'POST', [], [], [], $json));
        $this->assertSame(422, $response->getStatusCode(), (string) $response->getBody());
        $this->assertSame(1, $ran);
    }

    public function test_a_policy_is_found_by_its_name_and_refuses_guests(): void
    {
        $this->boot();
        $this->make(new MakeModelCommand(), 'Note');
        $this->make(new MakePolicyCommand(), 'Note');
        require $this->base . '/app/Models/Note.php';
        require $this->base . '/app/Policies/NotePolicy.php';

        /** @var class-string<Model> $class */
        $class = 'App\\Models\\Note';
        $note = (new $class())->forceFill(['user_id' => 7]);
        $gate = new Gate();

        $this->assertTrue($gate->forUser((new User())->forceFill(['id' => 7]))->allows('update', $note));
        $this->assertFalse($gate->forUser((new User())->forceFill(['id' => 8]))->allows('update', $note));
        $this->assertFalse($gate->allows('update', $note));

        try {
            $gate->authorize('delete', $note);
            $this->fail('A guest was allowed.');
        } catch (AuthorizationException $e) {
            $this->assertInstanceOf(HttpException::class, $e);
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_a_factory_fills_and_saves_models(): void
    {
        $this->boot();
        $this->make(new MakeModelCommand(), 'Tag');
        [$code, $output] = $this->make(new MakeFactoryCommand(), 'Tag');
        $this->assertSame(0, $code, $output);
        require $this->base . '/app/Models/Tag.php';
        require $this->base . '/database/factories/TagFactory.php';
        Schema::create('tags', function (\Exora\Database\Schema\Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        /** @var class-string<Factory<Model>> $factory */
        $factory = 'Database\\Factories\\TagFactory';
        $this->assertFalse($factory::new()->make()->exists());
        $this->assertCount(3, $factory::new()->createMany(3));
        $this->assertSame('fixed', $factory::new()->state(['name' => 'fixed'])->create()->getAttribute('name'));
        $this->assertSame('given', $factory::new()->state(['name' => 'fixed'])->create(['name' => 'given'])->getAttribute('name'));
        $this->assertSame(5, (int) DB::table('tags')->count());
    }

    public function test_a_command_is_found_by_the_console(): void
    {
        $app = $this->boot();
        [$code, $output] = $this->make(new MakeCommandCommand(), 'SendReport');
        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('php exora app:send-report', $output);
        require $this->base . '/app/Console/Commands/SendReport.php';

        $command = (new Kernel($app))->console()->find('app:send-report');
        $this->assertNotNull($command);
        [$code, $output] = $this->make($command);
        $this->assertSame(0, $code);
        $this->assertStringContainsString('Done ...', $output);
    }

    public function test_the_table_name_is_read_from_the_migration_name(): void
    {
        $this->boot();
        $this->make(new MakeMigrationCommand(), 'create_blog_posts_table');
        $this->make(new MakeMigrationCommand(), 'Comment');
        $files = glob($this->base . '/database/migrations/*.php') ?: [];
        $code = implode('', array_map(static fn (string $file): string => (string) file_get_contents($file), $files));

        $this->assertStringContainsString("Schema::create('blog_posts',", $code);
        $this->assertStringContainsString("Schema::create('comments',", $code);
    }

    public function test_crud_needs_known_field_types_and_usable_names(): void
    {
        $this->assertTrue(CrudField::parse('note:text?')->nullable);
        $this->assertFalse(CrudField::parse('live:boolean?')->nullable);
        $this->assertSame('required|string|max:255', CrudField::parse('title')->rules());

        foreach (['id:integer', 'created_at:date', 'Name:string', 'a-b:string', "x':string", 'size:huge'] as $definition) {
            try {
                CrudField::parse($definition);
                $this->fail("[{$definition}] was accepted.");
            } catch (\InvalidArgumentException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }

    public function test_crud_without_a_login_must_be_asked_for_and_overwrites_nothing(): void
    {
        $this->boot();
        mkdir($this->base . '/routes');
        file_put_contents($this->base . '/routes/api.php', "<?php\n");

        [$code, $output] = $this->make(new MakeCrudCommand(), 'Gadget');
        $this->assertSame(1, $code);
        $this->assertStringContainsString('--public', $output);
        $this->assertFileDoesNotExist($this->base . '/app/Models/Gadget.php');

        [$code, $output] = $this->make(new MakeCrudCommand(), 'Gadget', '--public');
        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString("resource('api/gadgets'", (string) file_get_contents($this->base . '/routes/api.php'));
        $model = (string) file_get_contents($this->base . '/app/Models/Gadget.php');
        file_put_contents($this->base . '/app/Models/Gadget.php', $model . '// mine');

        [$code, $output] = $this->make(new MakeCrudCommand(), 'Gadget', '--public');
        $this->assertSame(1, $code, $output);
        $this->assertStringEndsWith('// mine', (string) file_get_contents($this->base . '/app/Models/Gadget.php'));
        $this->assertCount(1, glob($this->base . '/database/migrations/*.php') ?: []);
    }

    public function test_admin_pages_are_generated_behind_the_admin_middleware(): void
    {
        $this->boot();
        mkdir($this->base . '/routes');
        mkdir($this->base . '/resources/views/layouts', 0777, true);
        file_put_contents($this->base . '/resources/views/layouts/panel.exo.php', "    {{-- make:admin adds links here --}}\n");

        file_put_contents($this->base . '/resources/views/layouts/base.exo.php', "\n");
        file_put_contents($this->base . '/routes/auth.php', "<?php\n");

        // Without routes/admin.php the project has no administrators.
        $this->assertSame(1, $this->make(new MakeCrudCommand(admin: true), 'Widget')[0]);
        file_put_contents($this->base . '/routes/admin.php', "<?php\n");
        $this->assertSame(1, $this->make(new MakeCrudCommand(admin: true), 'Widget', '--public')[0]);

        [$code, $output] = $this->make(new MakeCrudCommand(admin: true), 'Widget', 'label:string');
        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString("'auth', 'admin'", (string) file_get_contents($this->base . '/routes/admin.php'));
        $this->assertStringContainsString("resource('admin/widgets'", (string) file_get_contents($this->base . '/routes/admin.php'));
        $this->assertStringContainsString("whereContains('label', \$search)", (string) file_get_contents($this->base . '/app/Http/Controllers/Admin/WidgetController.php'));
        $this->assertFileExists($this->base . '/resources/views/admin/widgets/index.exo.php');
        $menu = (string) file_get_contents($this->base . '/resources/views/layouts/panel.exo.php');
        $this->assertStringContainsString("'href' => '/admin/widgets'", $menu);
        $this->assertStringContainsString('{{-- make:admin adds links here --}}', $menu);
    }

    public function test_admin_pages_for_choices_and_relations_and_an_existing_model(): void
    {
        $this->boot();
        mkdir($this->base . '/routes');
        mkdir($this->base . '/resources/views/layouts', 0777, true);
        mkdir($this->base . '/app/Models', 0777, true);
        file_put_contents($this->base . '/resources/views/layouts/base.exo.php', "\n");
        file_put_contents($this->base . '/routes/auth.php', "<?php\n");
        file_put_contents($this->base . '/routes/admin.php', "<?php\n");

        [$code, $output] = $this->make(new MakeCrudCommand(admin: true), 'Gizmo', 'name:string', 'state:choice:new,sold_out', 'owner:belongs:User');
        $this->assertSame(0, $code, $output);
        $read = fn (string $path): string => (string) file_get_contents($this->base . '/' . $path);

        $this->assertStringContainsString('in:new,sold_out', $read('app/Http/Requests/GizmoRequest.php'));
        $this->assertStringContainsString("belongsTo(\\Exora\\Auth\\User::class, 'owner_id')", $read('app/Models/Gizmo.php'));
        $this->assertStringContainsString("->with('owner')", $read('app/Http/Controllers/Admin/GizmoController.php'));
        $this->assertStringContainsString('<option value="sold_out"', $read('resources/views/admin/gizmos/form.exo.php'));
        $this->assertStringContainsString('{!! $gizmos->links() !!}', $read('resources/views/admin/gizmos/index.exo.php'));
        $this->assertStringContainsString("foreignId('owner_id')->constrained('users')", $read((string) str_replace($this->base . '/', '', (glob($this->base . '/database/migrations/*gizmos*') ?: [''])[0])));
        $this->assertFileExists($this->base . '/tests/Feature/AdminGizmoTest.php');
        $this->assertStringContainsString('admin/gizmos/options/{field}', $read('routes/admin.php'));
        $this->assertStringContainsString('use Exora\\Database\\Orm\\Choices;', $read('app/Http/Controllers/Admin/GizmoController.php'));
        $this->assertStringContainsString('public function options(Request $request, string $field): array', $read('app/Http/Controllers/Admin/GizmoController.php'));
        $this->assertStringContainsString('data-source="/admin/gizmos/options/owner_id"', $read('resources/views/admin/gizmos/form.exo.php'));

        // Ordinary pages must not list every account.
        [$code, $output] = $this->make(new MakeCrudCommand(), 'Errand', 'owner:belongs:User');
        $this->assertSame(1, $code, $output);
        $this->assertFileDoesNotExist($this->base . '/app/Models/Errand.php');

        // A model that is already there is kept; its fields come from the table.
        Schema::create('crates', function (\Exora\Database\Schema\Blueprint $table): void {
            $table->id();
            $table->string('code');
            $table->integer('weight')->nullable();
            $table->timestamps();
        });
        $model = "<?php\n\nnamespace App\\Models;\n\nclass Crate extends \\Exora\\Database\\Orm\\Model\n{\n}\n";
        file_put_contents($this->base . '/app/Models/Crate.php', $model);
        require_once $this->base . '/app/Models/Crate.php';

        [$code, $output] = $this->make(new MakeCrudCommand(admin: true), 'Crate');
        $this->assertSame(0, $code, $output);
        $this->assertSame($model, $read('app/Models/Crate.php'));
        $this->assertStringContainsString("'weight' => 'nullable|integer", $read('app/Http/Requests/CrateRequest.php'));
        $this->assertSame([], glob($this->base . '/database/migrations/*crates*') ?: []);
    }

    public function test_the_admin_role_is_given_and_taken_from_the_terminal(): void
    {
        $this->boot();
        $this->assertSame(1, $this->make(new AdminCommand(), 'a@example.test')[0]);

        Schema::create('users', function (\Exora\Database\Schema\Blueprint $table): void {
            $table->id();
            $table->string('email');
            $table->string('role')->default('user');
        });
        DB::table('users')->insert(['email' => 'a@example.test']);
        $role = static fn (): mixed => DB::table('users')->first()['role'] ?? null;

        $this->assertSame(1, $this->make(new AdminCommand(), 'nobody@example.test')[0]);
        $this->assertSame(0, $this->make(new AdminCommand(), 'A@example.test')[0]);
        $this->assertSame('admin', $role());
        $this->assertSame(0, $this->make(new AdminCommand(grant: false), 'a@example.test')[0]);
        $this->assertSame('user', $role());
    }

    public function test_an_account_can_be_made_from_the_terminal(): void
    {
        $this->boot();
        Schema::create('users', function (\Exora\Database\Schema\Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('password');
            $table->string('role')->default('user');
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamps();
        });

        [$code, $output] = $this->make(new \Exora\Console\Commands\UserCreateCommand(), 'Ani@Example.test', 'Ani', '--role=admin');
        $this->assertSame(0, $code, $output);
        $user = DB::table('users')->first();
        $this->assertSame(['ani@example.test', 'admin'], [$user['email'] ?? null, $user['role'] ?? null]);
        preg_match('/: ([0-9a-f]{16})/', $output, $shown);
        $this->assertTrue(\Exora\Auth\Hash::check($shown[1] ?? '', (string) ($user['password'] ?? '')));

        $this->assertSame(1, $this->make(new \Exora\Console\Commands\UserCreateCommand(), 'ani@example.test', 'Ani')[0]);
        $this->assertSame(1, $this->make(new \Exora\Console\Commands\UserCreateCommand(), 'x', 'Ani')[0]);
    }

    public function test_a_model_that_is_not_found_is_a_404(): void
    {
        $app = $this->boot();
        $router = new Router();
        $app->instance(Router::class, $router);
        $router->get('/gone', fn () => throw new ModelNotFoundException('no'));

        $response = (new HttpKernel($app, $router))->handle(Request::create('/gone', 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json']));

        $this->assertSame(404, $response->getStatusCode(), (string) $response->getBody());
    }

    public function test_tests_go_to_their_folders(): void
    {
        $this->boot();
        $this->make(new MakeTestCommand(), 'Note');
        $this->make(new MakeTestCommand(), 'PriceTest', '--unit');

        $this->assertStringContainsString('use Tests\\TestCase;', (string) file_get_contents($this->base . '/tests/Feature/NoteTest.php'));
        $this->assertStringContainsString('use PHPUnit\\Framework\\TestCase;', (string) file_get_contents($this->base . '/tests/Unit/PriceTest.php'));
    }

    public function test_add_to_migrations_change_the_table(): void
    {
        $this->boot();
        $this->make(new \Exora\Console\Commands\MakeMigrationCommand(), 'add_stock_to_products_table');
        $files = glob($this->base . '/database/migrations/*add_stock*') ?: [];
        $code = (string) file_get_contents($files[0]);

        $this->assertStringContainsString("Schema::table('products'", $code);
        $this->assertStringNotContainsString('Schema::create', $code);
    }

    public function test_an_existing_app_key_needs_force(): void
    {
        file_put_contents($this->base . '/.env', "APP_KEY=base64:keep\n");
        $this->boot();

        $this->assertSame(1, $this->make(new \Exora\Console\Commands\KeyGenerateCommand())[0]);
        $this->assertSame("APP_KEY=base64:keep\n", file_get_contents($this->base . '/.env'));
        $this->assertSame(0, $this->make(new \Exora\Console\Commands\KeyGenerateCommand(), '--force')[0]);
        $this->assertStringNotContainsString('base64:keep', (string) file_get_contents($this->base . '/.env'));
    }

    public function test_a_broken_photo_is_a_validation_error_and_a_cut_export_says_so(): void
    {
        $this->boot();
        mkdir($this->base . '/routes');
        mkdir($this->base . '/resources/views/layouts', 0777, true);
        file_put_contents($this->base . '/resources/views/layouts/base.exo.php', "\n");
        file_put_contents($this->base . '/routes/web.php', "<?php\n");

        [$code, $output] = $this->make(new MakeCrudCommand(), 'Trinket', 'label:string', 'photo:image', '--public');
        $this->assertSame(0, $code, $output);
        require $this->base . '/app/Http/Requests/TrinketRequest.php';
        require $this->base . '/app/Http/Controllers/TrinketController.php';
        $file = $this->base . '/broken.png';
        // A valid header with nothing behind it.
        file_put_contents($file, "\x89PNG\r\n\x1a\n\0\0\0\rIHDR\0\0\0\x01\0\0\0\x01\x08\x02\0\0\0");
        $upload = new \Exora\Http\Message\UploadedFile($file, 'broken.png', 'image/png', 30);
        // Generated a moment ago, so named in pieces.
        /** @var class-string<\Exora\Http\FormRequest> $class */
        $class = implode('\\', ['App', 'Http', 'Requests', 'TrinketRequest']);
        $form = (new $class())->resolve(Request::create('/trinkets', 'POST', ['label' => 'x'], [], ['photo' => $upload]));
        /** @var class-string $controller */
        $controller = implode('\\', ['App', 'Http', 'Controllers', 'TrinketController']);

        try {
            (new \ReflectionMethod($controller, 'uploads'))->invoke(new $controller(), $form);
            $this->fail('A broken picture was accepted.');
        } catch (\Exora\Http\Exception\ValidationException $e) {
            $this->assertArrayHasKey('photo', $e->getErrors());
        }

        $code = (string) file_get_contents($this->base . '/app/Http/Controllers/TrinketController.php');
        $this->assertStringContainsString('->limit(10001)', $code);
        $this->assertStringContainsString('Only the first 10,000 rows', $code);
    }

    private function boot(): Application
    {
        $app = new Application($this->base);
        $app->registerProviders(DefaultProviders::all());
        $app->bootstrap();

        return $app;
    }

    /**
     * @return array{int, string}
     */
    private function make(Command $command, string ...$arguments): array
    {
        $stream = fopen('php://memory', 'r+b');
        $this->assertNotFalse($stream);
        $code = $command->handle(new Input(array_values(['exora', ...$arguments])), new Output($stream));
        rewind($stream);

        return [$code, (string) stream_get_contents($stream)];
    }

    private function delete(string $path): void
    {
        foreach (scandir($path) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            is_dir("$path/$item") ? $this->delete("$path/$item") : unlink("$path/$item");
        }

        rmdir($path);
    }
}
