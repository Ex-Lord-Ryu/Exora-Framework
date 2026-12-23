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
