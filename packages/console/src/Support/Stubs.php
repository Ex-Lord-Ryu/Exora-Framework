<?php

declare(strict_types=1);

namespace Exora\Console\Support;

class Stubs
{
    /**
     * @return array<string, string>
     */
    public static function all(): array
    {
        return [
            'model' => <<<'PHP'
<?php

declare(strict_types=1);

namespace {{ namespace }};

use Exora\Database\Orm\Model;

class {{ class }} extends Model
{
    protected string $table = '{{ table }}';

    /** @var list<string> */
    protected array $fillable = [];

    /** @var array<string, string> */
    protected array $casts = [];
}
PHP,

            'pdf' => <<<'PHP'
<?php

declare(strict_types=1);

namespace {{ namespace }};

use Exora\Pdf\Column;
use Exora\Pdf\Document;
use Exora\Pdf\Template;

/**
 * Use it with: Pdf::template(new {{ class }}($data))->download('file.pdf')
 */
class {{ class }} extends Template
{
    public function build(Document $pdf): void
    {
        $this->start($pdf, '{{ class }}');
        $pdf->table($this->rows('items'), [
            'name' => Column::text($this->label('Item')),
            'amount' => Column::money($this->label('Amount'), $this->currency()),
        ], sum: ['amount']);
        $this->notes($pdf);
        $this->sign($pdf, [$this->label('Prepared by')]);
    }
}
PHP,

            'controller' => <<<'PHP'
<?php

declare(strict_types=1);

namespace {{ namespace }};

use Exora\Http\Request;
use Exora\Http\Response;

class {{ class }}
{
    public function index(): array
    {
        return ['data' => []];
    }

    public function show(Request $request, string $id): array
    {
        return ['id' => $id];
    }
}
PHP,

            'migration' => <<<'PHP'
<?php

declare(strict_types=1);

use Exora\Database\Migrations\Migration;
use Exora\Database\Schema;
use Exora\Database\Schema\Blueprint;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('{{ table }}', function (Blueprint $table): void {
            $table->id();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('{{ table }}');
    }
};
PHP,

            'middleware' => <<<'PHP'
<?php

declare(strict_types=1);

namespace {{ namespace }};

use Closure;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

class {{ class }}
{
    public function handle(ServerRequestInterface $request, Closure $next): ResponseInterface
    {
        return $next($request);
    }
}
PHP,

            'agent' => <<<'PHP'
<?php

declare(strict_types=1);

namespace {{ namespace }};

use Exora\Ai\Agent;

class {{ class }} extends Agent
{
    public function instructions(): string
    {
        return 'Bantu pengguna dengan singkat dan jelas.';
    }

    /**
     * @return list<\Exora\Ai\Tool\Tool>
     */
    public function tools(): array
    {
        return [];
    }
}
PHP,

            'tool' => <<<'PHP'
<?php

declare(strict_types=1);

namespace {{ namespace }};

use Exora\Ai\Tool\Tool;

class {{ class }} extends Tool
{
    public function name(): string
    {
        return '{{ tool }}';
    }

    public function description(): string
    {
        return 'Describe what this tool does.';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [],
            'required' => [],
        ];
    }

    public function handle(array $arguments): mixed
    {
        return ['ok' => true];
    }
}
PHP,

            'job' => <<<'PHP'
<?php

declare(strict_types=1);

namespace {{ namespace }};

use Exora\Queue\Job;

class {{ class }} extends Job
{
    public function __construct(public string $payload = '')
    {
    }

    public function handle(): void
    {
        //
    }
}
PHP,

            'seeder' => <<<'PHP'
<?php

declare(strict_types=1);

namespace Database\Seeders;

use Exora\Database\Seeder;

class {{ class }} extends Seeder
{
    public function run(): void
    {
        //
    }
}
PHP,
        ];
    }

    public static function get(string $name): string
    {
        $stubs = self::all();

        if (!isset($stubs[$name])) {
            throw new \InvalidArgumentException("Unknown stub [{$name}].");
        }

        return $stubs[$name];
    }
}
