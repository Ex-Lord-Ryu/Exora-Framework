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

    protected string $description = 'Create model, migration, controller, pages, routes, and test: Car name:string price:integer (--api, --public)';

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
        'Name' => 'Nama',
        'Description' => 'Deskripsi',
        'Export' => 'Ekspor',
        'Only the first 10,000 rows are here. Search to get the rest.' => 'Hanya 10.000 baris pertama. Gunakan pencarian untuk mendapat sisanya.',
        'This photo cannot be read. Try another one.' => 'Foto ini tidak bisa dibaca. Coba foto lain.',
        'View' => 'Lihat',
        'Remove' => 'Hapus',
        'Current file' => 'Berkas saat ini',
        'Download' => 'Unduh',
        'Price' => 'Harga',
        'Weight' => 'Berat',
        'Active' => 'Aktif',
        'Owner' => 'Pemilik',
        'Title' => 'Judul',
        'Code' => 'Kode',
        'Stock' => 'Stok',
        'Quantity' => 'Jumlah',
        'Amount' => 'Nominal',
        'Total' => 'Total',
        'Date' => 'Tanggal',
        'Status' => 'Status',
        'State' => 'Keadaan',
        'Note' => 'Catatan',
        'Notes' => 'Catatan',
        'Email' => 'Email',
        'Phone' => 'Telepon',
        'Address' => 'Alamat',
        'City' => 'Kota',
        'Category' => 'Kategori',
        'Type' => 'Jenis',
        'Brand' => 'Merek',
        'Color' => 'Warna',
        'Size' => 'Ukuran',
        'Photo' => 'Foto',
        'Image' => 'Gambar',
        'Year' => 'Tahun',
        'Month' => 'Bulan',
        'Branch' => 'Cabang',
        'Customer' => 'Pelanggan',
        'Supplier' => 'Pemasok',
        'Product' => 'Produk',
        'Products' => 'Produk',
        'User' => 'Pengguna',
        'Users' => 'Pengguna',
        'Content' => 'Isi',
        'Author' => 'Penulis',
        'Published' => 'Terbit',
        'Contact' => 'Kontak',
        'Birthday' => 'Tanggal lahir',
        'New' => 'Baru',
        'Sold' => 'Terjual',
        'Open' => 'Buka',
        'Closed' => 'Tutup',
        'Draft' => 'Draf',
        'Paid' => 'Lunas',
        'Pending' => 'Menunggu',
    ];

    /**
     * @param bool $admin "make:admin": the pages live under /admin, for
     *                    administrators only, with search and sorting
     */
    public function __construct(private readonly bool $admin = false)
    {
        if ($admin) {
            $this->name = 'make:admin';
            $this->description = 'Administrator pages for a model, new or existing: Car [name:string status:choice:new,sold owner:belongs:User]';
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

        $app = app();
        $exists = static fn (string $path): bool => is_file($app->basePath($path));
        $given = array_slice($input->arguments(), 1);
        // make:admin also works for a model that is already there.
        $existing = $this->admin && $exists("app/Models/{$class}.php");
        $definitions = $given;

        if ($definitions === [] && $existing) {
            $definitions = $this->fromDatabase($class);

            if ($definitions === []) {
                $output->error(Locale::choose(
                    "Model {$class} sudah ada tetapi tabelnya belum: jalankan migrate dulu, atau sebutkan kolomnya.",
                    "Model {$class} exists but its table does not: run migrate first, or list the fields.",
                ));

                return 1;
            }
        }

        $fields = [];

        foreach ($definitions ?: ['name:string', 'description:text?'] as $definition) {
            $field = CrudField::parse($definition);
            $fields[$field->name] = $field;
        }

        $fields = array_values($fields);

        $api = $input->hasOption('api') || !$exists('resources/views/layouts/base.exo.php');

        if (array_filter($fields, static fn (CrudField $f): bool => $f->isUpload()) !== [] && ($api || $this->typed($fields) === [])) {
            $output->error(Locale::choose(
                'image dan file hanya untuk halaman web, dan perlu minimal satu field lain.',
                'image and file are for web pages only, and need at least one other field.',
            ));

            return 1;
        }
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

        // Such a list would show the name of every account to anyone signed in.
        if (!$this->admin && !$api && array_filter($fields, static fn (CrudField $f): bool => $f->type === 'belongs' && $f->related === 'User')) {
            $output->error(Locale::choose(
                'belongs:User hanya untuk make:admin: di halaman biasa, semua pengguna akan melihat nama semua akun.',
                'belongs:User is for make:admin only: on ordinary pages every user would see the name of every account.',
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
        $makeMigration = true;

        if ($existing) {
            // What is already there is used as it is.
            $makeMigration = $migrations === [] && !$this->tableExists($table);
            $migrations = [];
            unset($files["app/Models/{$class}.php"]);

            if ($exists("app/Http/Requests/{$class}Request.php")) {
                unset($files["app/Http/Requests/{$class}Request.php"]);
            }
        }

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

        if ($makeMigration) {
            $migration = 'database/migrations/' . date('Y_m_d_His') . "_create_{$table}_table.php";
            $files[$migration] = StrictTypes::apply(strtr(CrudStubs::migration(), $names + [
                '%columns%' => $this->lines($fields, static fn (CrudField $f): string => $f->column(), 12),
            ]));
        }

        foreach ($files as $path => $content) {
            FileWriter::write($app->basePath($path), $content);
            $output->writeln('  ' . $path);
        }

        $this->routes($app->basePath($routes), $names, $api, $public, !$api && $this->options($fields) !== '', array_filter($fields, static fn (CrudField $f): bool => $f->isUpload()) !== []);
        $output->writeln('  ' . $routes);

        if (is_file(RouteCache::path($app->basePath()))) {
            unlink(RouteCache::path($app->basePath()));
            $output->writeln(Locale::choose('Cache route dihapus; jalankan route:cache lagi bila perlu.', 'Route cache removed; run route:cache again if you need it.'));
        }
        $this->translate($files, $fields, $names, $output);

        if (!$api) {
            $this->styles($app->basePath('public/css/app.css'));
            $this->menu($app->basePath('resources/views/layouts/panel.exo.php'), $names, $public, $output);
        }

        if ($existing) {
            $output->writeln(Locale::choose(
                "Model {$class} dipakai apa adanya. Pastikan \$fillable memuat: ",
                "Model {$class} is used as it is. Make sure \$fillable has: ",
            ) . implode(', ', array_map(static fn (CrudField $f): string => $f->name, $fields)));
        }

        foreach ($fields as $field) {
            if ($field->type === 'belongs' && !$exists("app/Models/{$field->related}.php") && $field->related !== 'User') {
                $output->writeln(Locale::choose("Model {$field->related} belum ada: make:model {$field->related}", "Model {$field->related} is not there yet: make:model {$field->related}"));
            }
        }

        $script = $app->basePath('public/js/app.js');

        if (!$api && $this->options($fields) !== '' && is_file($script) && !str_contains((string) file_get_contents($script), 'data-source')) {
            $output->writeln(Locale::choose(
                'public/js/app.js versi lama: salin dari Exora-Skeleton agar pilihan bisa dicari (tanpa itu hanya 50 pertama yang tampil).',
                'public/js/app.js is an older one: copy it from Exora-Skeleton to search the lists (without it only the first 50 show).',
            ));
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
                '%relations%' => $this->relations($fields),
            ]),
            "app/Http/Requests/{$class}Request.php" => strtr(CrudStubs::request(), $names + [
                '%rules%' => $this->lines($fields, static fn (CrudField $f): string => "'{$f->name}' => {$f->rulesCode()},", 12),
                '%attributes%' => $this->lines($fields, static fn (CrudField $f): string => "'{$f->name}' => __('{$f->label()}'),", 12),
            ]),
        ];
        $values = ['%values%' => $this->lines(array_values(array_filter($fields, static fn (CrudField $f): bool => !$f->isUpload())), static fn (CrudField $f): string => $f->value(), 12)];

        $model = 'App\\Models\\' . $class;
        $existing = $this->admin && is_file(app()->basePath("app/Models/{$class}.php"));
        $with = [];

        foreach ($fields as $field) {
            if (!$api && $field->type === 'belongs' && (!$existing || method_exists($model, $field->relation()))) {
                $with[] = "'{$field->relation()}'";
            }
        }

        $values['%with%'] = $with === [] ? '' : '->with(' . implode(', ', $with) . ')';

        if ($api) {
            $files["app/Http/Controllers/Api/{$class}Controller.php"] = strtr(CrudStubs::apiController(), $names + $values);
            $files["tests/Feature/{$class}Test.php"] = $this->apiTest($names, $fields, $public);
        } else {
            $panel = !$public && is_file(app()->basePath('resources/views/layouts/panel.exo.php'));
            $layout = [
                '%layout%' => $panel ? 'layouts.panel' : 'layouts.public',
                '%wrapper%' => $panel ? 'panel__page' : 'container page',
            ];
            $controller = strtr(
                $this->admin ? CrudStubs::adminController() : CrudStubs::controller(),
                $names + $values + ['%options%' => $this->options($fields)] + $this->listing($names, $fields) + $this->actions($names, $fields),
            );
            $controller = $this->imports($controller);

            // Administrator controllers live in their own folder.
            if ($this->admin) {
                $files["app/Http/Controllers/Admin/{$class}Controller.php"] = str_replace('namespace App\\Http\\Controllers;', 'namespace App\\Http\\Controllers\\Admin;', $controller);
            } else {
                $files["app/Http/Controllers/{$class}Controller.php"] = $controller;
            }
            $files["resources/views/{$names['%views%']}/index.exo.php"] = strtr(strtr($this->listView($fields), $layout + [
                // The panel layout shows the message itself.
                '%status%' => $panel ? '' : "        @if(session('status'))\n            @include('components.alert', ['message' => session('status')])\n        @endif\n",
                '%headings%' => $this->lines($fields, static fn (CrudField $f): string => "<th scope=\"col\">{{ __('{$f->label()}') }}</th>", 28),
                '%cells%' => $this->cells($names, $fields),
            ]), $names);
            $files["resources/views/{$names['%views%']}/show.exo.php"] = strtr(CrudStubs::show(), $names + $layout + [
                '%rows%' => $this->lines($fields, static fn (CrudField $f): string => "<dt>{{ __('{$f->label()}') }}</dt>\n                    <dd>" . $f->cell($names['%one%'], $names['%uri%'], true) . '</dd>', 20),
            ]);
            $files["resources/views/{$names['%views%']}/form.exo.php"] = strtr(CrudStubs::form(), $names + $layout + [
                '%enctype%' => array_filter($fields, static fn (CrudField $f): bool => $f->isUpload()) === [] ? '' : ' enctype="multipart/form-data"',
                '%controls%' => str_replace("\n", "\n" . str_repeat(' ', 20), implode("\n", array_map(static fn (CrudField $f): string => $f->control($names['%one%'], $names['%uri%']), $fields))),
            ]);
            $test = $this->admin ? "Admin{$class}Test" : "{$class}Test";
            $files["tests/Feature/{$test}.php"] = str_replace("class {$class}Test ", "class {$test} ", $this->webTest($names, $fields, $public));
        }

        foreach ($files as $path => $content) {
            if (!str_ends_with($path, '.exo.php')) {
                $files[$path] = StrictTypes::apply($content);
            }
        }

        return $files;
    }

    /**
     * What the web controller does with uploads and in an exported sheet.
     *
     * @param array<string, string> $names
     * @param list<CrudField>       $fields
     *
     * @return array<string, string>
     */
    private function actions(array $names, array $fields): array
    {
        $class = $names['%Class%'];
        $one = '$' . $names['%one%'];
        $uploads = array_values(array_filter($fields, static fn (CrudField $f): bool => $f->isUpload()));
        $shown = array_values(array_filter($fields, static fn (CrudField $f): bool => !$f->isUpload()));
        $parts = [
            '%exportcells%' => $this->lines($shown, static fn (CrudField $f): string => $f->export($names['%one%']) . ',', 16),
            '%exportheadings%' => implode(', ', array_map(static fn (CrudField $f): string => "__('{$f->label()}')", $shown)),
            '%stored%' => '$this->values($request)',
            '%update%' => "{$one} = {$class}::findOrFail(\$id);\n        {$one}->fill(\$this->values(\$request));\n        {$one}->save();",
            '%destroy%' => "{$class}::findOrFail(\$id)->delete();",
            '%file%' => '',
            '%uploads%' => '',
        ];

        if ($uploads === []) {
            return $parts;
        }

        $columns = implode(', ', array_map(static fn (CrudField $f): string => "'{$f->name}'", $uploads));
        $old = implode(', ', array_map(static fn (CrudField $f): string => "{$one}->{$f->name}", $uploads));
        $taken = '';

        foreach ($uploads as $field) {
            $store = "\$values['{$field->name}'] = Uploads::{$field->type}(\$file, '{$names['%table%']}');";

            // A picture that is damaged or too large is the sender's to fix.
            if ($field->type === 'image') {
                $store = "try {\n                {$store}\n"
                    . "            } catch (ImageException) {\n"
                    . "                Uploads::forget(...array_values(\$values));\n"
                    . "                \$message = __('This photo cannot be read. Try another one.');\n"
                    . "                throw new ValidationException(\$message, ['{$field->name}' => [\$message]]);\n"
                    . "            }";
            }

            $taken .= "\n        \$file = \$request->request()->file('{$field->name}');\n\n"
                . "        if (Uploads::given(\$file)) {\n"
                . "            {$store}\n"
                . ($field->nullable ? "        } elseif (\$request->request()->input('remove_{$field->name}')) {\n            \$values['{$field->name}'] = null;\n" : '')
                . "        }\n";
        }

        return [
            '%stored%' => '$this->values($request) + $this->uploads($request)',
            '%update%' => "{$one} = {$class}::findOrFail(\$id);\n        \$uploads = \$this->uploads(\$request);\n"
                . "        \$replaced = array_map(static fn (string \$column) => {$one}->getAttribute(\$column), array_keys(\$uploads));\n"
                . "        {$one}->fill(\$this->values(\$request) + \$uploads);\n        {$one}->save();\n        Uploads::forget(...\$replaced);",
            '%destroy%' => "{$one} = {$class}::findOrFail(\$id);\n        {$one}->delete();\n        Uploads::forget({$old});",
            '%file%' => "\n    public function file(int \$id, string \$field): Response\n    {\n"
                . "        if (!in_array(\$field, [{$columns}], true)) {\n            throw new NotFoundHttpException();\n        }\n\n"
                . "        return Uploads::response({$class}::findOrFail(\$id)->getAttribute(\$field), \$field . '-' . \$id);\n    }\n",
            '%uploads%' => "    /**\n     * The files that came with the form, stored.\n     *\n     * @return array<string, string|null>\n     */\n"
                . "    private function uploads({$class}Request \$request): array\n    {\n        \$values = [];\n{$taken}\n        return \$values;\n    }\n\n",
        ] + $parts;
    }

    /**
     * The cells of one row. The classes say what a phone's card shows: the
     * picture, the title, the first amount, four more, and nothing else.
     *
     * @param array<string, string> $names
     * @param list<CrudField>       $fields
     */
    private function cells(array $names, array $fields): string
    {
        $title = $this->typed($fields)[0] ?? null;
        $photo = null;
        $price = null;

        foreach ($fields as $field) {
            if ($field->type === 'image') {
                $photo ??= $field;
            } elseif ($field->type === 'money' && $field !== $title) {
                $price ??= $field;
            }
        }

        $facts = 0;
        $cells = [];

        foreach ($fields as $field) {
            $class = match (true) {
                $field === $title => 'card-title',
                $field === $photo => 'card-photo',
                $field === $price => 'card-price',
                !$field->isUpload() && $facts++ < 4 => 'card-fact',
                default => 'card-more',
            };
            $cells[] = "<td data-label=\"{{ __('{$field->label()}') }}\" class=\"{$class}\">" . $field->cell($names['%one%'], $names['%uri%']) . '</td>';
        }

        return implode("\n" . str_repeat(' ', 32), $cells);
    }

    /**
     * The options() action, when a list is filled from another table.
     *
     * @param list<CrudField> $fields
     */
    private function options(array $fields): string
    {
        $sources = [];

        foreach ($fields as $field) {
            if ($field->type === 'belongs') {
                $sources[] = "'{$field->name}' => {$field->relatedClass()}::class,";
            }
        }

        return $sources === [] ? '' : strtr(CrudStubs::optionsAction(), ['%sources%' => implode("\n            ", $sources)]);
    }

    private function imports(string $controller): string
    {
        $needed = [];

        if (str_contains($controller, 'public function options(')) {
            array_push($needed, 'Exora\\Database\\Orm\\Choices', 'Exora\\Http\\Exception\\NotFoundHttpException', 'Exora\\Http\\Request');
        }

        if (str_contains($controller, 'Uploads::')) {
            array_push($needed, 'Exora\\Http\\Exception\\NotFoundHttpException', 'Exora\\Http\\Uploads');
        }

        if (str_contains($controller, 'catch (ImageException)')) {
            array_push($needed, 'Exora\\Http\\Exception\\ValidationException', 'Exora\\Image\\ImageException');
        }

        // The stubs may have either kind of line ending.
        $newline = str_contains($controller, "\r\n") ? "\r\n" : "\n";

        foreach (array_unique($needed) as $class) {
            if (!str_contains($controller, "use {$class};")) {
                $controller = str_replace('use Exora\\Http\\Response;', "use {$class};{$newline}use Exora\\Http\\Response;", $controller);
            }
        }

        return $controller;
    }

    /**
     * @param list<CrudField> $fields
     */
    private function relations(array $fields): string
    {
        $code = '';

        foreach ($fields as $field) {
            if ($field->type === 'belongs') {
                $related = $field->relatedClass();
                $code .= "\n    public function {$field->relation()}(): \\Exora\\Database\\Orm\\Relations\\BelongsTo\n    {\n"
                    . "        return \$this->belongsTo({$related}::class, '{$field->name}');\n    }\n";
            }
        }

        return $code;
    }

    private function tableExists(string $table): bool
    {
        try {
            return \Exora\Database\DB::connection()->getSchemaBuilder()->hasTable($table);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Field definitions read from the table of an existing model.
     *
     * @return list<string>
     */
    private function fromDatabase(string $class): array
    {
        $model = "App\\Models\\{$class}";
        $instance = class_exists($model) ? new $model() : null;
        $instance = $instance instanceof \Exora\Database\Orm\Model ? $instance : null;
        $table = $instance?->getTable() ?? Str::plural(Str::snake($class));

        if (!$this->tableExists($table)) {
            return [];
        }

        $schema = \Exora\Database\DB::connection()->getSchemaBuilder();
        $foreign = array_column($schema->getForeignKeys($table), 'on', 'column');
        $definitions = [];
        // An existing form request knows more than the column types do.
        $request = app()->basePath("app/Http/Requests/{$class}Request.php");
        $rules = is_file($request) ? (string) file_get_contents($request) : '';

        foreach ($schema->getColumns($table) as $column) {
            $name = (string) $column['name'];
            $type = strtolower((string) $column['type']);

            if (in_array($name, ['id', 'created_at', 'updated_at', 'deleted_at'], true) || preg_match('/^[a-z][a-z0-9_]*$/', $name) !== 1) {
                continue;
            }

            $kind = match (true) {
                isset($foreign[$name]) && str_ends_with($name, '_id') => 'belongs:' . ($foreign[$name] === 'users' ? 'User' : Str::studly(Str::singular((string) $foreign[$name]))),
                // SQLite stores a boolean as a number; the model may know better.
                $instance?->hasCast($name, 'boolean') === true, str_contains($type, 'bool'), $type === 'tinyint(1)' => 'boolean',
                str_contains($type, 'int') => 'integer',
                str_contains($type, 'decimal') || str_contains($type, 'numeric') || str_contains($type, 'double') || str_contains($type, 'float') => 'decimal',
                str_contains($type, 'timestamp') || str_contains($type, 'datetime') => 'datetime',
                $type === 'date' => 'date',
                str_contains($type, 'text') => 'text',
                str_contains($name, 'email') => 'email',
                default => 'string',
            };

            $rule = preg_match("/'{$name}'\s*=>\s*'([^']*)'/", $rules, $match) === 1 ? $match[1] : '';

            if ($kind === 'string' && preg_match('/(^|\|)email(\||$)/', $rule) === 1) {
                $kind = 'email';
            } elseif ($kind === 'string' && preg_match('/(^|\|)in:([A-Za-z0-9_,-]+)/', $rule, $in) === 1) {
                $kind = 'choice:' . $in[2];
            }

            $definitions[] = $name . ':' . $kind . ($column['nullable'] ? '?' : '');
        }

        return $definitions;
    }

    /**
     * The parts of the list that depend on the fields.
     *
     * @param array<string, string> $names
     * @param list<CrudField>       $fields
     *
     * @return array<string, string>
     */
    private function listing(array $names, array $fields): array
    {
        $text = array_values(array_filter($fields, static fn (CrudField $f): bool => in_array($f->type, ['string', 'text', 'email', 'url', 'phone', 'choice'], true)));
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
     * @param list<CrudField> $fields
     */
    private function listView(array $fields): string
    {
        $headings = $this->lines($fields, static fn (CrudField $f): string => $f->isUpload() ? "<th scope=\"col\">{{ __('{$f->label()}') }}</th>" : "<th scope=\"col\"><a href=\"{{ \$sorted('{$f->name}') }}\">{{ __('{$f->label()}') }}{{ \$mark('{$f->name}') }}</a></th>", 28);
        $searchable = array_filter($fields, static fn (CrudField $f): bool => in_array($f->type, ['string', 'text', 'email', 'url', 'phone', 'choice'], true));

        return strtr(CrudStubs::index(), [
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
     * The fields a form sends as text.
     *
     * @param list<CrudField> $fields
     *
     * @return list<CrudField>
     */
    private function typed(array $fields): array
    {
        return array_values(array_filter($fields, static fn (CrudField $f): bool => !$f->isUpload()));
    }

    /**
     * Input that must be refused, or one that leaves everything empty.
     *
     * @param list<CrudField> $fields
     */
    private function invalid(array $fields): string
    {
        $fields = $this->typed($fields);

        foreach ($fields as $field) {
            $wrong = match ($field->type) {
                'integer', 'decimal', 'money', 'date', 'datetime', 'email', 'url', 'phone', 'boolean' => 'wrong',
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
        $helper = '';

        foreach ($fields as $field) {
            if ($field->type === 'belongs') {
                $signIn .= "\$this->related('{$field->relatedTable()}');\n        ";
                $helper = CrudStubs::relatedHelper();
            }
        }

        $changed = match ($first->type) {
            'string', 'text', 'email', 'url', 'phone' => "\$this->assertSame('{$first->sample(2)}', {$names['%Class%']}::findOrFail(\$id)->getAttribute('{$first->name}'));",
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

        $uploads = array_values(array_filter($fields, static fn (CrudField $f): bool => $f->isUpload()));
        $files = '';

        if ($uploads !== []) {
            // A one-pixel picture, or a few words.
            $files = ', [], [' . implode(', ', array_map(static fn (CrudField $f): string => "'{$f->name}' => " . ($f->type === 'image'
                ? "\$this->file('a.png', (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='), 'image/png')"
                : "\$this->file('a.txt', 'Sample', 'text/plain')"), $uploads)) . ']';
        }

        return strtr(CrudStubs::test(), $names + [
            '%files%' => $files,
            '%helper%' => $helper,
            '%guest%' => $guest,
            '%sign_in%' => $signIn,
            '%first%' => $this->input($this->typed($fields), 1),
            '%second%' => $this->input($this->typed($fields), 2),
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
    private function routes(string $path, array $names, bool $api, bool $public, bool $options, bool $uploads): void
    {
        $folder = $api ? 'Api\\' : ($this->admin ? 'Admin\\' : '');
        $controller = '\\App\\Http\\Controllers\\' . $folder . $names['%Class%'] . 'Controller::class';
        $uri = ($api ? 'api/' : '') . $names['%uri%'];
        $line = "\\Exora\\Http\\Route::resource('{$uri}', {$controller});";
        // Before the resource, so "options" or "export" is never taken for an id.
        $before = [];

        if (!$api) {
            $before[] = "{$uri}/export', [{$controller}, 'export'";
        }

        if ($options) {
            $before[] = "{$uri}/options/{field}', [{$controller}, 'options'";
        }

        if ($uploads && !$api) {
            $before[] = "{$uri}/{id}/file/{field}', [{$controller}, 'file'";
        }

        foreach (array_reverse($before) as $route) {
            $line = "\\Exora\\Http\\Route::get('{$route}]);\n" . ($public ? '' : '    ') . $line;
        }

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
     * @param array<string, string> $files  path => content
     * @param list<CrudField>       $fields
     * @param array<string, string> $names
     */
    private function translate(array $files, array $fields, array $names, Output $output): void
    {
        $catalog = new Catalog(app()->basePath());
        $keys = [$names['%Title%'], $names['%Titles%'], ...array_map(static fn (CrudField $f): string => $f->label(), $fields)];
        $options = [];

        foreach ($fields as $field) {
            array_push($options, ...array_map(CrudField::optionLabel(...), $field->options));
        }

        // Only what the new files really say, so lang:check stays quiet.
        $code = implode("\n", $files);
        $links = str_contains($code, '->links()') ? ['Previous', 'Next', 'Pages'] : [];
        $keys = array_values(array_filter(
            array_unique([...$keys, ...$options, ...array_keys(self::INDONESIAN)]),
            static fn (string $key): bool => in_array($key, $links, true) || str_contains($code, "__('" . str_replace("'", "\\'", $key) . "'"),
        ));

        foreach ($catalog->locales() as $locale) {
            $lines = $catalog->read($locale);
            $added = 0;

            foreach ($keys as $key) {
                if (!array_key_exists($key, $lines)) {
                    // Empty shows the English text until someone translates it.
                    $lines[$key] = match ($locale) {
                        'en' => $key,
                        // Unknown words stay empty, so lang:check asks for them.
                        'id' => self::INDONESIAN[$key] ?? '',
                        default => '',
                    };
                    $added++;
                }
            }

            if ($added > 0) {
                $catalog->write($locale, $lines);
            }

            $untranslated = array_values(array_filter($keys, static fn (string $key): bool => ($lines[$key] ?? '') === ''));

            if ($locale === 'id' && $untranslated !== []) {
                $output->writeln(Locale::choose(
                    'Belum diterjemahkan, isi di lang/id.php: ',
                    'Not translated yet, fill them in lang/id.php: ',
                ) . implode(', ', $untranslated));
            }
        }
    }

    private function styles(string $path): void
    {
        if (!is_file($path)) {
            return;
        }

        $css = (string) file_get_contents($path);

        if (!str_contains($css, '.crud__head')) {
            file_put_contents($path, CrudStubs::css(), FILE_APPEND);
        }

        if (!str_contains($css, '.pagination')) {
            file_put_contents($path, "\n" . CrudStubs::paginationCss(), FILE_APPEND);
        }

        if (!str_contains($css, '.thumb')) {
            file_put_contents($path, "\n" . CrudStubs::pagesCss(), FILE_APPEND);
        }
    }

    /**
     * A link in the dashboard's side menu, after "Dashboard".
     *
     * @param array<string, string> $names
     */
    private function menu(string $path, array $names, bool $public, Output $output): void
    {
        if ($public || !is_file($path)) {
            return;
        }

        $code = (string) file_get_contents($path);
        // The side menu of the signed-in area shows an icon beside each link.
        $icon = $this->admin || str_ends_with($path, 'panel.exo.php') ? ", 'icon' => 'box'" : '';
        $link = "@include('components.nav-link', ['href' => '/{$names['%uri%']}', 'label' => __('{$names['%Titles%']}'){$icon}])";
        $quick = '{{-- make:crud and make:admin put one page here --}}';

        if (str_contains($code, "'label' => __('{$names['%Titles%']}')")) {
            $output->writeln(Locale::choose(
                "Menu sudah punya \"{$names['%Titles%']}\": ganti salah satu labelnya di resources/views/layouts.",
                "The menu already has \"{$names['%Titles%']}\": rename one of the labels in resources/views/layouts.",
            ));
        }

        // Room for one: the first page made. It then needs no place under "More".
        if (str_contains($code, $quick)) {
            $entry = $link;

            // Shown only to those who may open it.
            if ($this->admin) {
                $newline = str_contains($code, "\r\n") ? "\r\n" : "\n";
                preg_match('/^([ \t]*)' . preg_quote($quick, '/') . '/m', $code, $match);
                $indent = $match[1] ?? '';
                $entry = '@if($admin)' . $newline . $indent . '    ' . $link . $newline . $indent . '@endif';
            }

            $code = str_replace($quick, $entry, $code);
            $link = str_replace('])', ", 'tab' => true])", $link);
        }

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
