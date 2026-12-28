<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Lang\Catalog;
use Exora\Console\Output;
use Exora\Console\Support\CrudField;
use Exora\Console\Support\CrudStubs;
use Exora\Console\Support\FileWriter;
use Exora\Console\Support\StrictTypes;
use Exora\Core\Support\Locale;
use Exora\Core\Support\Str;
use Exora\Http\Router\RouteCache;

/**
 * php exora make:crud Product name:string price:integer note:text?
 */
class MakeCrudCommand extends Command
{
    protected string $name = 'make:crud';

    protected string $description = 'Create model, migration, controller, pages, routes, and test (--api, --public)';

    protected ?array $accepts = ['api', 'public'];

    private const INDONESIAN = [
        'Add' => 'Tambah',
        'Edit' => 'Ubah',
        'Save' => 'Simpan',
        'Back' => 'Kembali',
        'Delete' => 'Hapus',
        'Yes, delete it' => 'Ya, hapus',
        'This cannot be undone.' => 'Tidak bisa dikembalikan.',
        'No data yet.' => 'Belum ada data.',
        'Actions' => 'Aksi',
        'Pages' => 'Halaman',
        'Previous' => 'Sebelumnya',
        'Next' => 'Berikutnya',
        'Page :page of :last' => 'Halaman :page dari :last',
        'Saved.' => 'Tersimpan.',
        'Deleted.' => 'Terhapus.',
        'Yes' => 'Ya',
        'No' => 'Tidak',
        'Search' => 'Cari',
        'Sort by' => 'Urutkan',
        'Nothing found.' => 'Tidak ditemukan.',
    ];

    /**
     * @param bool $admin "make:admin": the pages live under /admin, for
     *                    administrators only, with search and sorting
     */
    public function __construct(private readonly bool $admin = false)
    {
        if ($admin) {
            $this->name = 'make:admin';
            $this->description = 'Create administrator pages for a model: list with search and sorting, add, change, delete';
        }
    }

    public function handle(Input $input, Output $output): int
    {
        $class = Str::studly((string) $input->argument(0, ''));
        $reserved = ['Class', 'Function', 'List', 'Array', 'Default', 'Interface', 'Trait', 'Enum', 'Namespace', 'New', 'Public', 'Private', 'Static', 'Switch', 'Match', 'Print', 'Echo'];

        if (preg_match('/^[A-Z][A-Za-z0-9]{0,50}$/', $class) !== 1 || in_array($class, $reserved, true)) {
            $output->error($this->admin ? 'Usage: php exora make:admin <Name> [field:type ...]' : 'Usage: php exora make:crud <Name> [field:type ...] [--api] [--public]');
            $output->writeln('Types: ' . implode(', ', CrudField::TYPES) . '. Add "?" when it may be empty: note:text?');

            return 1;
        }

        $definitions = array_slice($input->arguments(), 1) ?: ['name:string', 'description:text?'];
        $fields = [];

        foreach ($definitions as $definition) {
            $field = CrudField::parse($definition);
            $fields[$field->name] = $field;
        }

        $fields = array_values($fields);
        $app = app();
        $exists = static fn (string $path): bool => is_file($app->basePath($path));

        $api = $input->hasOption('api') || !$exists('resources/views/layouts/base.exo.php');
        $public = $input->hasOption('public');
        $accounts = $exists('database/migrations/2026_12_23_000001_create_users_table.php') || $exists('routes/auth.php');

        if ($this->admin && ($api || $public || !$exists('routes/admin.php'))) {
            $output->error(Locale::choose(
                'make:admin membuat halaman untuk admin: tidak bisa dengan --api atau --public, dan proyek perlu routes/admin.php (lihat panduan upgrade).',
                'make:admin creates pages for administrators: not with --api or --public, and the project needs routes/admin.php (see the upgrade guide).',
            ));

            return 1;
        }

        // Without a login, anyone could change the data: only on request.
        if (!$public && !$accounts) {
            $output->error(Locale::choose(
                'Proyek ini tidak punya login, jadi siapa pun bisa mengubah datanya. Tambahkan --public kalau memang itu maunya.',
                'This project has no login, so anyone could change the data. Add --public if that is what you want.',
            ));

            return 1;
        }

        $table = Str::plural(Str::snake($class));
        $uri = str_replace('_', '-', $table);
        // Pages for administrators live apart, in the address and on disk.
        $prefix = $this->admin ? 'admin/' : '';
        $names = [
            '%Class%' => $class,
            '%table%' => $table,
            '%uri%' => $prefix . $uri,
            '%views%' => $prefix . $table,
            '%one%' => lcfirst($class),
            '%many%' => lcfirst(Str::studly($table)),
            '%one_snake%' => Str::snake($class),
            '%Title%' => ucfirst(str_replace('_', ' ', Str::snake($class))),
            '%Titles%' => ucfirst(str_replace('_', ' ', $table)),
        ];

        // A plural that equals the singular would name two variables alike.
        if ($names['%one%'] === $names['%many%']) {
            $names['%many%'] .= 'List';
        }

        $routes = $this->admin ? 'routes/admin.php' : ($api ? 'routes/api.php' : 'routes/web.php');
        $files = $this->files($names, $fields, $api, $public);
        $migrations = glob($app->basePath("database/migrations/*_create_{$table}_table.php")) ?: [];
        $taken = [...array_filter(array_keys($files), $exists), ...$migrations];

        if (!$exists($routes)) {
            $output->error("{$routes} not found.");

            return 1;
        }

        if (str_contains((string) file_get_contents($app->basePath($routes)), "resource('" . ($api ? 'api/' : '') . "{$names['%uri%']}'")) {
            $taken[] = "{$routes}: /{$names['%uri%']}";
        }

        // All or nothing: nothing of yours is overwritten.
        if ($taken !== []) {
            $output->error(Locale::choose('Sudah ada, tidak ada yang diubah: ', 'Already there, nothing was changed: ') . implode(', ', $taken));

            return 1;
        }

        $migration = 'database/migrations/' . date('Y_m_d_His') . "_create_{$table}_table.php";
        $files[$migration] = StrictTypes::apply(strtr(CrudStubs::migration(), $names + [
            '%columns%' => $this->lines($fields, static fn (CrudField $f): string => $f->column(), 12),
        ]));

        foreach ($files as $path => $content) {
            FileWriter::write($app->basePath($path), $content);
            $output->writeln('  ' . $path);
        }

        $this->routes($app->basePath($routes), $names, $api, $public);
        $output->writeln('  ' . $routes);

        if (is_file(RouteCache::path($app->basePath()))) {
            unlink(RouteCache::path($app->basePath()));
            $output->writeln(Locale::choose('Cache route dihapus; jalankan route:cache lagi bila perlu.', 'Route cache removed; run route:cache again if you need it.'));
        }
        $this->translate(array_keys($files), $fields, $names);

        if (!$api) {
            $this->styles($app->basePath('public/css/app.css'));
            $this->menu($app->basePath('resources/views/layouts/panel.exo.php'), $names, $public);
        }

        $output->newLine();
        $output->success(Locale::choose('Selesai. Jalankan: php exora migrate', 'Done. Run: php exora migrate'));
        $output->writeln(($api ? '/api/' : '/') . $names['%uri%']);

        if ($this->admin) {
            $output->writeln(Locale::choose(
                'Hanya admin yang bisa membukanya. Menambah admin: php exora admin:add <email>',
                'Only administrators can open it. To add one: php exora admin:add <email>',
            ));
        } elseif ($public) {
            $output->writeln(Locale::choose(
                'Perhatian: tanpa login, siapa pun bisa menambah, mengubah, dan menghapus data ini.',
                'Careful: without a login, anyone can add, change, and delete this data.',
            ));
        } else {
            $output->writeln(Locale::choose(
                "Semua pengguna yang login melihat dan bisa mengubah semua data. Untuk membatasi per pemilik: make:policy {$class}",
                "Every signed-in user sees and can change all records. To limit them to an owner: make:policy {$class}",
            ));
        }

        return 0;
    }

    /**
     * @param array<string, string> $names
     * @param list<CrudField>       $fields
     *
     * @return array<string, string> path => content, without the migration
     */
    private function files(array $names, array $fields, bool $api, bool $public): array
    {
        $class = $names['%Class%'];
        $casts = [];

        foreach ($fields as $field) {
            if ($field->cast() !== null) {
                $casts[] = "'{$field->name}' => '{$field->cast()}'";
            }
        }

        $files = [
            "app/Models/{$class}.php" => strtr(CrudStubs::model(), $names + [
                '%fillable%' => implode(', ', array_map(static fn (CrudField $f): string => "'{$f->name}'", $fields)),
                '%casts%' => implode(', ', $casts),
            ]),
            "app/Http/Requests/{$class}Request.php" => strtr(CrudStubs::request(), $names + [
                '%rules%' => $this->lines($fields, static fn (CrudField $f): string => "'{$f->name}' => '{$f->rules()}',", 12),
                '%attributes%' => $this->lines($fields, static fn (CrudField $f): string => "'{$f->name}' => __('{$f->label()}'),", 12),
            ]),
        ];
        $values = ['%values%' => $this->lines($fields, static fn (CrudField $f): string => $f->value(), 12)];

        if ($api) {
            $files["app/Http/Controllers/Api/{$class}Controller.php"] = strtr(CrudStubs::apiController(), $names + $values);
            $files["tests/Feature/{$class}Test.php"] = $this->apiTest($names, $fields, $public);
        } else {
            $panel = !$public && is_file(app()->basePath('resources/views/layouts/panel.exo.php'));
            $layout = [
                '%layout%' => $panel ? 'layouts.panel' : 'layouts.public',
                '%wrapper%' => $panel ? 'panel__page' : 'container page',
            ];
            $files["app/Http/Controllers/{$class}Controller.php"] = strtr(
                $this->admin ? CrudStubs::adminController() : CrudStubs::controller(),
                $names + $values + ($this->admin ? $this->listing($names, $fields) : []),
            );
            $files["resources/views/{$names['%views%']}/index.exo.php"] = strtr(strtr($this->admin ? $this->adminIndex($names, $fields) : CrudStubs::index(), $layout + [
                // The panel layout shows the message itself.
                '%status%' => $panel ? '' : "        @if(session('status'))\n            @include('components.alert', ['message' => session('status')])\n        @endif\n",
                '%headings%' => $this->lines($fields, static fn (CrudField $f): string => "<th scope=\"col\">{{ __('{$f->label()}') }}</th>", 28),
                '%cells%' => $this->lines($fields, static fn (CrudField $f): string => "<td data-label=\"{{ __('{$f->label()}') }}\">" . $f->cell($names['%one%']) . '</td>', 32),
            ]), $names);
            $files["resources/views/{$names['%views%']}/form.exo.php"] = strtr(CrudStubs::form(), $names + $layout + [
                '%controls%' => str_replace("\n", "\n" . str_repeat(' ', 20), implode("\n", array_map(static fn (CrudField $f): string => $f->control($names['%one%']), $fields))),
            ]);
            $files["tests/Feature/{$class}Test.php"] = $this->webTest($names, $fields, $public);
        }

        foreach ($files as $path => $content) {
            if (!str_ends_with($path, '.exo.php')) {
                $files[$path] = StrictTypes::apply($content);
            }
        }

        return $files;
    }

    /**
     * The parts of the administrator's list that depend on the fields.
     *
     * @param array<string, string> $names
     * @param list<CrudField>       $fields
     *
     * @return array<string, string>
     */
    private function listing(array $names, array $fields): array
    {
        $text = array_values(array_filter($fields, static fn (CrudField $f): bool => in_array($f->type, ['string', 'text', 'email'], true)));
        $search = '';

        if ($text !== []) {
            $conditions = implode('', array_map(
                static fn (CrudField $f, int $i): string => ($i === 0 ? 'whereContains' : 'orWhereContains') . "('{$f->name}', \$search)->",
                $text,
                array_keys($text),
            ));
            $search = "\n        if (\$search !== '') {\n            \$query->where(function (\$query) use (\$search): void {\n                \$query->"
                . substr($conditions, 0, -2) . ";\n            });\n        }\n";
        }

        return [
            '%sortable%' => implode(', ', ["'id'", ...array_map(static fn (CrudField $f): string => "'{$f->name}'", $fields)]),
            '%search%' => $search,
        ];
    }

    /**
     * @param array<string, string> $names
     * @param list<CrudField>       $fields
     */
    private function adminIndex(array $names, array $fields): string
    {
        $headings = $this->lines($fields, static fn (CrudField $f): string => "<th scope=\"col\"><a href=\"{{ \$sorted('{$f->name}') }}\">{{ __('{$f->label()}') }}{{ \$mark('{$f->name}') }}</a></th>", 28);
        $searchable = array_filter($fields, static fn (CrudField $f): bool => in_array($f->type, ['string', 'text', 'email'], true));

        return strtr(CrudStubs::adminIndex(), [
            '%searchform%' => $searchable === [] ? '' : CrudStubs::searchForm(),
            '%sortheadings%' => $headings,
        ]);
    }

    /**
     * @param list<CrudField>              $fields
     * @param callable(CrudField): string $line
     */
    private function lines(array $fields, callable $line, int $indent): string
    {
        return implode("\n" . str_repeat(' ', $indent), array_map($line, $fields));
    }

    /**
     * @param list<CrudField> $fields
     */
    private function input(array $fields, int $variant): string
    {
        return implode(', ', array_map(static fn (CrudField $f): string => "'{$f->name}' => '{$f->sample($variant)}'", $fields));
    }

    /**
     * Input that must be refused, or one that leaves everything empty.
     *
     * @param list<CrudField> $fields
     */
    private function invalid(array $fields): string
    {
        foreach ($fields as $field) {
            $wrong = match ($field->type) {
                'integer', 'decimal', 'date', 'datetime', 'email', 'boolean' => 'wrong',
                default => !$field->nullable ? '' : null,
            };

            if ($wrong !== null) {
                $valid = array_values(array_filter($fields, static fn (CrudField $f): bool => $f !== $field));
                $rest = $valid === [] ? '' : $this->input($valid, 1) . ', ';

                return $rest . "'{$field->name}' => '{$wrong}'";
            }
        }

        // Only optional text: longer than the column takes.
        return "'{$fields[0]->name}' => str_repeat('a', 70000)";
    }

    /**
     * @param array<string, string> $names
     * @param list<CrudField>       $fields
     */
    private function webTest(array $names, array $fields, bool $public): string
    {
        $guest = $public ? '' : strtr(<<<'PHP'
    public function test_guests_are_sent_to_log_in(): void
    {
        $this->assertSame('/login', $this->get('/%uri%')->getHeaderLine('Location'));
    }


PHP, $names);

        $signIn = $public ? '' : "\$this->get('/register');\n        \$this->post('/register', ['name' => 'Test', 'email' => 'test@example.test', 'password' => 'secret123!', 'password_confirmation' => 'secret123!']);\n        ";
        $first = $fields[0];
        $changed = match ($first->type) {
            'string', 'text', 'email' => "\$this->assertSame('{$first->sample(2)}', {$names['%Class%']}::findOrFail(\$id)->getAttribute('{$first->name}'));",
            default => "\$this->assertSame(1, {$names['%Class%']}::query()->count());",
        };

        if ($this->admin) {
            $signIn .= "\\Exora\\Database\\DB::table('users')->update(['role' => 'admin']);\n        ";
            $guest .= strtr(<<<'PHP'
    public function test_only_administrators_get_in(): void
    {
        $this->get('/register');
        $this->post('/register', ['name' => 'Test', 'email' => 'test@example.test', 'password' => 'secret123!', 'password_confirmation' => 'secret123!']);
        $this->assertSame(403, $this->get('/%uri%')->getStatusCode());
    }


PHP, $names);
        }

        return strtr(CrudStubs::test(), $names + [
            '%guest%' => $guest,
            '%sign_in%' => $signIn,
            '%first%' => $this->input($fields, 1),
            '%second%' => $this->input($fields, 2),
            '%changed%' => $changed,
            '%invalid%' => $this->invalid($fields),
        ]);
    }

    /**
     * @param array<string, string> $names
     * @param list<CrudField>       $fields
     */
    private function apiTest(array $names, array $fields, bool $public): string
    {
        $body = $public ? <<<'PHP'
    public function test_%one_snake%_can_be_added_changed_and_deleted(): void
    {
        $this->assertSame(201, $this->post('/api/%uri%', [%first%])->getStatusCode());
        $id = %Class%::query()->firstOrFail()->getKey();

        $this->assertSame(200, $this->get('/api/%uri%')->getStatusCode());
        $this->assertSame(200, $this->post("/api/%uri%/{$id}", ['_method' => 'PUT', %second%])->getStatusCode());
        $this->assertSame(204, $this->post("/api/%uri%/{$id}", ['_method' => 'DELETE'])->getStatusCode());
        $this->assertSame(404, $this->get("/api/%uri%/{$id}")->getStatusCode());
    }

    public function test_invalid_input_is_not_saved(): void
    {
        $this->assertSame(422, $this->post('/api/%uri%', [%invalid%])->getStatusCode());
        $this->assertSame(0, %Class%::query()->count());
    }

PHP : <<<'PHP'
    public function test_a_token_is_needed(): void
    {
        $this->assertSame(401, $this->get('/api/%uri%')->getStatusCode());
        $this->assertSame(401, $this->post('/api/%uri%', [%first%])->getStatusCode());
        $this->assertSame(0, %Class%::query()->count());
    }

PHP;

        $replacements = $names + ['%first%' => $this->input($fields, 1), '%second%' => $this->input($fields, 2), '%invalid%' => $this->invalid($fields)];

        return strtr(CrudStubs::apiTest(), $names + ['%body%' => strtr($body, $replacements)]);
    }

    /**
     * @param array<string, string> $names
     */
    private function routes(string $path, array $names, bool $api, bool $public): void
    {
        $controller = '\\App\\Http\\Controllers\\' . ($api ? 'Api\\' : '') . $names['%Class%'] . 'Controller::class';
        $uri = ($api ? 'api/' : '') . $names['%uri%'];
        $options = $api ? '' : ", ['except' => ['show']]";
        $line = "\\Exora\\Http\\Route::resource('{$uri}', {$controller}{$options});";

        if (!$public) {
            $guard = $api ? "'auth:token'" : "'auth'";
            $bootstrap = (string) @file_get_contents(dirname($path, 2) . '/bootstrap/http.php');

            // Projects made before 1.4 have no "verified" to name.
            if (!$api && str_contains($bootstrap, "'verified'")) {
                $guard .= ", 'verified'";
            }

            if ($this->admin) {
                $guard .= ", 'admin'";
            }

            $line = "\\Exora\\Http\\Route::group(['middleware' => [{$guard}]], function (): void {\n    {$line}\n});";
        }

        $code = (string) file_get_contents($path);
        $newline = str_contains($code, "\r\n") ? "\r\n" : "\n";
        $block = "\n// {$names['%Class%']}\n{$line}\n";
        file_put_contents($path, rtrim($code) . $newline . str_replace("\n", $newline, $block));
    }

    /**
     * Add the new lines to every lang file, keeping what is there.
     *
     * @param list<string>          $files
     * @param list<CrudField>       $fields
     * @param array<string, string> $names
     */
    private function translate(array $files, array $fields, array $names): void
    {
        $catalog = new Catalog(app()->basePath());
        $keys = [$names['%Title%'], $names['%Titles%'], ...array_map(static fn (CrudField $f): string => $f->label(), $fields)];
        $words = array_keys(self::INDONESIAN);
        // Only the administrator's list has a search box.
        $words = $this->admin ? $words : array_diff($words, ['Search', 'Nothing found.']);
        $keys = array_values(array_unique([...$keys, ...$words]));

        foreach ($catalog->locales() as $locale) {
            $lines = $catalog->read($locale);
            $added = 0;

            foreach ($keys as $key) {
                if (!array_key_exists($key, $lines)) {
                    // Empty shows the English text until someone translates it.
                    $lines[$key] = match ($locale) {
                        'en' => $key,
                        'id' => self::INDONESIAN[$key] ?? '',
                        default => '',
                    };
                    $added++;
                }
            }

            if ($added > 0) {
                $catalog->write($locale, $lines);
            }
        }
    }

    private function styles(string $path): void
    {
        if (is_file($path) && !str_contains((string) file_get_contents($path), '.crud__head')) {
            file_put_contents($path, CrudStubs::css(), FILE_APPEND);
        }
    }

    /**
     * A link in the dashboard's side menu, after "Dashboard".
     *
     * @param array<string, string> $names
     */
    private function menu(string $path, array $names, bool $public): void
    {
        if ($public || !is_file($path)) {
            return;
        }

        $code = (string) file_get_contents($path);
        // The side menu of the signed-in area shows an icon beside each link.
        $icon = $this->admin || str_ends_with($path, 'panel.exo.php') ? ", 'icon' => 'box'" : '';
        $link = "@include('components.nav-link', ['href' => '/{$names['%uri%']}', 'label' => __('{$names['%Titles%']}'){$icon}])";

        if ($this->admin) {
            $code = (string) preg_replace_callback(
                '/^([ \t]*)\{\{-- make:admin adds links here --\}\}/m',
                static fn (array $match): string => $match[1] . $link . (str_contains($code, "\r\n") ? "\r\n" : "\n") . $match[0],
                $code,
                1,
            );
            file_put_contents($path, $code);

            return;
        }

        $code = (string) preg_replace_callback(
            '/^([ \t]*)@include\(\'components\.nav-link\', \[\'href\' => \'\/dashboard\'.*?(\R)/m',
            static fn (array $match): string => $match[0] . $match[1] . $link . $match[2],
            $code,
            1,
        );
        file_put_contents($path, $code);
    }
}
