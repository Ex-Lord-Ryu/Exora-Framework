<?php

declare(strict_types=1);

namespace Exora\Console\Support;

/**
 * The files of make:crud. Placeholders are written %Name%, so that the views'
 * own "{{ }}" stays as it is.
 */
class CrudStubs
{
    public static function model(): string
    {
        return <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Models;

use Exora\Database\Orm\Model;

class %Class% extends Model
{
    protected string $table = '%table%';

    /** @var list<string> */
    protected array $fillable = [%fillable%];

    /** @var array<string, string> */
    protected array $casts = [%casts%];
%relations%}

PHP;
    }

    public static function migration(): string
    {
        return <<<'PHP'
<?php

declare(strict_types=1);

use Exora\Database\Migrations\Migration;
use Exora\Database\Schema;
use Exora\Database\Schema\Blueprint;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('%table%', function (Blueprint $table): void {
            $table->id();
            %columns%
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('%table%');
    }
};

PHP;
    }

    public static function request(): string
    {
        return <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Exora\Http\FormRequest;

class %Class%Request extends FormRequest
{
    public function rules(): array
    {
        return [
            %rules%
        ];
    }

    public function attributes(): array
    {
        return [
            %attributes%
        ];
    }
}

PHP;
    }

    public static function controller(): string
    {
        return <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\%Class%Request;
use App\Models\%Class%;
use Exora\Http\Request;
use Exora\Excel\Excel;
use Exora\Http\Response;
use Exora\View\View;

class %Class%Controller
{
    public function index(Request $request): View
    {
        [$query, $search, $sort, $direction] = $this->listing($request);

        return view('%views%.index', ['%many%' => $query->paginate(15), 'search' => $search, 'sort' => $sort, 'direction' => $direction]);
    }

    public function show(int $id): View
    {
        return view('%views%.show', ['%one%' => %Class%::query()%with%->findOrFail($id)]);
    }

    public function export(Request $request): Response
    {
        [$query] = $this->listing($request);
        $rows = [];

        // One more than is shown, to know whether something was left out.
        foreach ($query->limit(10001)->get() as $%one%) {
            $rows[] = [
                %exportcells%
            ];
        }

        if (count($rows) > 10000) {
            $rows[10000] = [__('Only the first 10,000 rows are here. Search to get the rest.')];
        }

        return Excel::download('%table%.xlsx', $rows, [%exportheadings%]);
    }
%file%
    public function create(): View
    {
        return view('%views%.form', ['%one%' => new %Class%()]);
    }

    public function store(%Class%Request $request): Response
    {
        %Class%::create(%stored%);

        return $this->done(__('Saved.'));
    }

    public function edit(int $id): View
    {
        return view('%views%.form', ['%one%' => %Class%::findOrFail($id)]);
    }

    public function update(%Class%Request $request, int $id): Response
    {
        %update%

        return $this->done(__('Saved.'));
    }

    public function destroy(int $id): Response
    {
        %destroy%

        return $this->done(__('Deleted.'));
    }

%options%    /**
     * The records the list shows, searched and sorted as asked.
     *
     * @return array{\Exora\Database\Orm\Builder, string, string, string}
     */
    private function listing(Request $request): array
    {
        $search = $request->query('q');
        $search = is_string($search) ? trim($search) : '';
        // Only these columns: the name goes into the query.
        $sort = in_array($request->query('sort'), [%sortable%], true) ? (string) $request->query('sort') : 'id';
        $direction = $request->query('dir') === 'asc' ? 'asc' : 'desc';
        $query = %Class%::query()%with%->orderBy($sort, $direction);
%search%
        return [$query, $search, $sort, $direction];
    }

%uploads%    /**
     * Only checked input reaches the database.
     *
     * @return array<string, mixed>
     */
    private function values(%Class%Request $request): array
    {
        $data = $request->validated();

        return [
            %values%
        ];
    }

    private function done(string $message): Response
    {
        session()->flash('status', $message);

        return Response::redirect('/%uri%');
    }
}

PHP;
    }

    public static function adminController(): string
    {
        return <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\%Class%Request;
use App\Models\%Class%;
use App\Support\ActivityLog;
use Exora\Http\Request;
use Exora\Excel\Excel;
use Exora\Http\Response;
use Exora\View\View;

class %Class%Controller
{
    public function index(Request $request): View
    {
        [$query, $search, $sort, $direction] = $this->listing($request);

        return view('%views%.index', ['%many%' => $query->paginate(15), 'search' => $search, 'sort' => $sort, 'direction' => $direction]);
    }

    public function show(int $id): View
    {
        return view('%views%.show', ['%one%' => %Class%::query()%with%->findOrFail($id)]);
    }

    public function export(Request $request): Response
    {
        [$query] = $this->listing($request);
        $rows = [];

        // One more than is shown, to know whether something was left out.
        foreach ($query->limit(10001)->get() as $%one%) {
            $rows[] = [
                %exportcells%
            ];
        }

        if (count($rows) > 10000) {
            $rows[10000] = [__('Only the first 10,000 rows are here. Search to get the rest.')];
        }

        return Excel::download('%table%.xlsx', $rows, [%exportheadings%]);
    }
%file%
    public function create(): View
    {
        return view('%views%.form', ['%one%' => new %Class%()]);
    }

    public function store(%Class%Request $request): Response
    {
        %Class%::create(%stored%);

        return $this->done(__('Saved.'));
    }

    public function edit(int $id): View
    {
        return view('%views%.form', ['%one%' => %Class%::findOrFail($id)]);
    }

    public function update(%Class%Request $request, int $id): Response
    {
        %update%

        return $this->done(__('Saved.'));
    }

    public function destroy(int $id): Response
    {
        %destroy%

        return $this->done(__('Deleted.'));
    }

%options%    /**
     * The records the list shows, searched and sorted as asked.
     *
     * @return array{\Exora\Database\Orm\Builder, string, string, string}
     */
    private function listing(Request $request): array
    {
        $search = $request->query('q');
        $search = is_string($search) ? trim($search) : '';
        // Only these columns: the name goes into the query.
        $sort = in_array($request->query('sort'), [%sortable%], true) ? (string) $request->query('sort') : 'id';
        $direction = $request->query('dir') === 'asc' ? 'asc' : 'desc';
        $query = %Class%::query()%with%->orderBy($sort, $direction);
%search%
        return [$query, $search, $sort, $direction];
    }

%uploads%    /**
     * Only checked input reaches the database.
     *
     * @return array<string, mixed>
     */
    private function values(%Class%Request $request): array
    {
        $data = $request->validated();

        return [
            %values%
        ];
    }

    private function done(string $message): Response
    {
        session()->flash('status', $message);
        ActivityLog::record(auth('session')->user()->getAuthIdentifier(), 'admin_data', app(Request::class));

        return Response::redirect('/%uri%');
    }
}

PHP;
    }

    /**
     * The action behind the search box of a "belongs" field.
     */
    public static function optionsAction(): string
    {
        return <<<'PHP'
    /**
     * Choices for the search box of a list, found by name.
     *
     * @return list<array{value: string, label: string}>
     */
    public function options(Request $request, string $field): array
    {
        $models = [
            %sources%
        ];
        $search = $request->query('q');

        return Choices::for($models[$field] ?? throw new NotFoundHttpException(), is_string($search) ? $search : '');
    }


PHP;
    }

    public static function apiController(): string
    {
        return <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\%Class%Request;
use App\Models\%Class%;
use Exora\Database\Query\Paginator;
use Exora\Http\Response;

class %Class%Controller
{
    public function index(): Paginator
    {
        return %Class%::query()%with%->orderBy('id', 'desc')->paginate(15);
    }

    public function show(int $id): %Class%
    {
        return %Class%::findOrFail($id);
    }

    public function store(%Class%Request $request): Response
    {
        return Response::json(%Class%::create($this->values($request)), 201);
    }

    public function update(%Class%Request $request, int $id): %Class%
    {
        $%one% = %Class%::findOrFail($id);
        $%one%->fill($this->values($request));
        $%one%->save();

        return $%one%;
    }

    public function destroy(int $id): Response
    {
        %Class%::findOrFail($id)->delete();

        return Response::make('', 204);
    }

    /**
     * Only checked input reaches the database.
     *
     * @return array<string, mixed>
     */
    private function values(%Class%Request $request): array
    {
        $data = $request->validated();

        return [
            %values%
        ];
    }
}

PHP;
    }

    public static function index(): string
    {
        return <<<'EXO'
@extends('%layout%')

@section('title', __('%Titles%'))

@section('content')
    @php
        $page = static fn (array $change): string => '/%uri%?' . http_build_query($change + ['q' => $search, 'sort' => $sort, 'dir' => $direction]);
        $sorted = static fn (string $column): string => $page(['sort' => $column, 'dir' => $sort === $column && $direction === 'asc' ? 'desc' : 'asc']);
        $mark = static fn (string $column): string => $sort !== $column ? '' : ($direction === 'asc' ? ' ▲' : ' ▼');
    @endphp
    <div class="%wrapper%">
        <div class="crud__head">
            <h2>{{ __('%Titles%') }}</h2>
            <div class="crud__actions">
                <a class="button button--small button--secondary" href="/%uri%/export?{{ http_build_query(['q' => $search, 'sort' => $sort, 'dir' => $direction]) }}">{{ __('Export') }}</a>
                <a class="button button--small" href="/%uri%/create">{{ __('Add') }}</a>
            </div>
        </div>
%status%%searchform%
        @if($%many%->total() === 0)
            <p class="empty">{{ $search === '' ? __('No data yet.') : __('Nothing found.') }}</p>
        @else
            <div class="table table--cards table--actions table--compact" tabindex="0" role="region" aria-label="{{ __('%Titles%') }}">
                <table>
                    <thead data-label="{{ __('Sort by') }}">
                        <tr>
                            %sortheadings%
                            <th scope="col">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($%many% as $%one%)
                            <tr>
                                %cells%
                                <td data-label="{{ __('Actions') }}" class="crud__row-actions card-actions"><a href="/%uri%/{{ $%one%->id }}">{{ __('View') }}</a> <a href="/%uri%/{{ $%one%->id }}/edit">{{ __('Edit') }}</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {!! $%many%->links() !!}
        @endif
    </div>
@endsection

EXO;
    }

    public static function show(): string
    {
        return <<<'EXO'
@extends('%layout%')

@section('title', __('%Title%'))

@section('content')
    <div class="%wrapper%">
        <div class="settings">
            <div class="crud__head">
                <h2>{{ __('%Title%') }}</h2>
                <a class="button button--small" href="/%uri%/{{ $%one%->id }}/edit">{{ __('Edit') }}</a>
            </div>

            <section class="card">
                <dl class="details">
                    %rows%
                </dl>
                <a class="button button--secondary" href="/%uri%">{{ __('Back') }}</a>
            </section>
        </div>
    </div>
@endsection

EXO;
    }

    public static function searchForm(): string
    {
        return <<<'EXO'

        <form class="search" method="get" action="/%uri%" role="search">
            <div class="field__control">
                <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('Search') }}" aria-label="{{ __('Search') }}">
            </div>
            <button type="submit" class="button button--secondary">{{ __('Search') }}</button>
        </form>

EXO;
    }

    public static function form(): string
    {
        return <<<'EXO'
@extends('%layout%')

@php $title = $%one%->exists() ? __('Edit') : __('Add'); @endphp

@section('title', $title . ' — ' . __('%Title%'))

@section('content')
    <div class="%wrapper%">
        <div class="settings">
            <h2>{{ $title }} — {{ __('%Title%') }}</h2>

            <section class="card">
                <form method="post" action="/%uri%{{ $%one%->exists() ? '/' . $%one%->id : '' }}"%enctype%>
                    {!! csrf_field() !!}
                    @if($%one%->exists())
                        @method('PUT')
                    @endif

                    %controls%

                    <button type="submit" class="button">{{ __('Save') }}</button>
                    <a class="button button--secondary" href="/%uri%">{{ __('Back') }}</a>
                </form>
            </section>

            @if($%one%->exists())
                <details class="card card--danger">
                    <summary>{{ __('Delete') }}</summary>
                    <p class="muted">{{ __('This cannot be undone.') }}</p>
                    <form method="post" action="/%uri%/{{ $%one%->id }}">
                        {!! csrf_field() !!}
                        @method('DELETE')
                        <button type="submit" class="button button--danger">{{ __('Yes, delete it') }}</button>
                    </form>
                </details>
            @endif
        </div>
    </div>
@endsection

EXO;
    }

    public static function test(): string
    {
        return <<<'PHP'
<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\%Class%;
use Tests\TestCase;

class %Class%Test extends TestCase
{
%guest%    public function test_%one_snake%_can_be_added_changed_and_deleted(): void
    {
        %sign_in%$this->get('/%uri%/create');
        $this->post('/%uri%', [%first%]%files%);
        $this->assertSame(1, %Class%::query()->count());

        $id = %Class%::query()->firstOrFail()->getKey();
        $this->assertSame(200, $this->get('/%uri%')->getStatusCode());
        $this->assertSame(200, $this->get("/%uri%/{$id}/edit")->getStatusCode());
        $this->assertSame(200, $this->get("/%uri%/{$id}")->getStatusCode());
        $this->assertSame(200, $this->get('/%uri%/export')->getStatusCode());

        $this->post("/%uri%/{$id}", ['_method' => 'PUT', %second%]);
        %changed%

        $this->post("/%uri%/{$id}", ['_method' => 'DELETE']);
        $this->assertSame(0, %Class%::query()->count());
    }

    public function test_invalid_input_is_not_saved(): void
    {
        %sign_in%$this->get('/%uri%/create');
        $this->post('/%uri%', [%invalid%]);
        $this->assertSame(0, %Class%::query()->count());
    }

    public function test_a_missing_%one_snake%_is_not_found(): void
    {
        %sign_in%$this->assertSame(404, $this->get('/%uri%/999999/edit')->getStatusCode());
    }
%helper%}

PHP;
    }

    /**
     * Added to a generated test whose records point to another table.
     */
    public static function relatedHelper(): string
    {
        return <<<'PHP'

    /**
     * Two records to choose from, with only what the table insists on.
     */
    private function related(string $table): void
    {
        $columns = \Exora\Database\DB::connection()->getSchemaBuilder()->getColumns($table);

        foreach ([1, 2] as $number) {
            $row = [];

            foreach ($columns as $column) {
                if ($column['nullable'] || $column['default'] !== null || $column['name'] === 'id') {
                    continue;
                }

                $type = strtolower($column['type']);
                $row[$column['name']] = match (true) {
                    str_contains($type, 'int') || str_contains($type, 'numeric') || str_contains($type, 'decimal') => $number,
                    str_contains($type, 'date') || str_contains($type, 'time') => '2026-01-0' . $number,
                    default => "related{$number}@example.test",
                };
            }

            \Exora\Database\DB::table($table)->insert($row === [] ? ['created_at' => null] : $row);
        }
    }

PHP;
    }

    public static function apiTest(): string
    {
        return <<<'PHP'
<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\%Class%;
use Tests\TestCase;

class %Class%Test extends TestCase
{
%body%}

PHP;
    }

    /**
     * Actions of the list, pictures, and the page of one record.
     */
    public static function pagesCss(): string
    {
        return <<<'CSS'
.crud__actions, .crud__row-actions a { display: inline-flex; gap: 0.5rem; }
.thumb { width: 3rem; height: 3rem; object-fit: cover; border-radius: var(--radius); vertical-align: middle; }
.thumb--large { width: auto; height: auto; max-width: 100%; max-height: 20rem; }
.details { display: grid; grid-template-columns: minmax(8rem, max-content) 1fr; gap: 0.5rem 1.5rem; margin: 0 0 1.25rem; }
.details dt { color: var(--muted); }
.details dd { margin: 0; overflow-wrap: anywhere; white-space: pre-line; }
/* Phones: a generated list shows a short card; "View" has the rest. */
@media (max-width: 640px) {
    .table--compact tbody tr { position: relative; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0.4rem 1rem; }
    .table--compact tbody td { display: block; text-align: left; overflow-wrap: anywhere; }
    .table--compact tbody td::before { display: block; font-size: 0.8rem; }
    .table--compact tbody .card-title { order: -2; grid-column: 1 / -1; font-weight: 700; }
    .table--compact tbody .card-price { order: -1; grid-column: 1 / -1; font-size: 1.05rem; }
    .table--compact tbody :is(.card-title, .card-price, .card-photo, .card-actions)::before { content: none; }
    .table--compact tbody .card-photo { position: absolute; top: 0.6rem; left: 0.9rem; }
    .table--compact tbody .card-photo:empty { display: none; }
    .table--compact .card-photo .thumb { width: 3.25rem; height: 3.25rem; }
    .table--compact tbody tr:has(.card-photo img) :is(.card-title, .card-price) { padding-left: 4.25rem; }
    .table--compact tbody tr:has(.card-photo img) .card-title { min-height: 1.6rem; }
    .table--compact tbody tr:has(.card-photo img):not(:has(.card-price)) .card-title { min-height: 3.25rem; }
    .table--compact tbody .card-more { display: none; }
    .table--compact tbody .card-actions { grid-column: 1 / -1; justify-self: end; }
}
CSS;
    }

    public static function paginationCss(): string
    {
        return <<<'CSS'
.pagination { display: flex; flex-wrap: wrap; justify-content: center; gap: 0.35rem; margin-top: 1.25rem; }
.pagination__link { min-width: 2.25rem; padding: 0.35rem 0.7rem; text-align: center; color: inherit; text-decoration: none; border: 1px solid var(--line); border-radius: var(--radius); }
.pagination__link--current { color: var(--bg); background: var(--ink); border-color: var(--ink); }
.pagination__gap { padding: 0.35rem 0.25rem; color: var(--muted); }
@media (min-width: 48rem) { .table--actions tr > :last-child { position: sticky; right: 0; background: var(--bg); box-shadow: -1px 0 0 var(--line); } }

CSS;
    }

    public static function css(): string
    {
        return <<<'CSS'

/* ---------- make:crud ---------- */
.field__control textarea { flex: 1; min-width: 0; padding: 0.55rem 0.9rem; font: inherit; color: inherit; background: transparent; border: 0; border-radius: var(--radius); outline: 0; resize: vertical; }
.crud__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; margin-bottom: 1.25rem; }
.field__control select { flex: 1; min-width: 0; padding: 0.55rem 0.9rem; font: inherit; color: inherit; background: var(--bg); border: 0; border-radius: var(--radius); outline: 0; }
.card summary { cursor: pointer; font-weight: 600; }

CSS;
    }
}
