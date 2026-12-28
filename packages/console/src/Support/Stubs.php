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

            'migration.ai' => <<<'PHP'
<?php

declare(strict_types=1);

use Exora\Database\Migrations\Migration;
use Exora\Database\Schema;
use Exora\Database\Schema\Blueprint;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('ai_conversations', function (Blueprint $table): void {
            $table->string('id', 100)->primary();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('ai_messages', function (Blueprint $table): void {
            $table->id();
            $table->string('conversation_id', 100)->index();
            $table->string('role', 20);
            $table->longText('content');
            $table->string('tool_call_id')->nullable();
            $table->string('name')->nullable();
            $table->json('tool_calls')->nullable();
            $table->integer('is_error')->default(0);
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_messages');
        Schema::dropIfExists('ai_conversations');
    }
};
PHP,

            'migration.table' => <<<'PHP'
<?php

declare(strict_types=1);

use Exora\Database\Migrations\Migration;
use Exora\Database\Schema;
use Exora\Database\Schema\Blueprint;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('{{ table }}', function (Blueprint $table): void {
            //
        });
    }

    public function down(): void
    {
        Schema::table('{{ table }}', function (Blueprint $table): void {
            //
        });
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

            'request' => <<<'PHP'
<?php

declare(strict_types=1);

namespace {{ namespace }};

use Exora\Http\FormRequest;

class {{ class }} extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:100',
        ];
    }
}
PHP,

            'policy' => <<<'PHP'
<?php

declare(strict_types=1);

namespace {{ namespace }};

use App\Models\{{ model }};
use Exora\Auth\Authenticatable;

/**
 * Who may do what with a {{ model }}. Guests are refused: $user is not nullable.
 */
class {{ class }}
{
    public function view(Authenticatable $user, {{ model }} ${{ variable }}): bool
    {
        return $this->owns($user, ${{ variable }});
    }

    public function update(Authenticatable $user, {{ model }} ${{ variable }}): bool
    {
        return $this->owns($user, ${{ variable }});
    }

    public function delete(Authenticatable $user, {{ model }} ${{ variable }}): bool
    {
        return $this->owns($user, ${{ variable }});
    }

    private function owns(Authenticatable $user, {{ model }} ${{ variable }}): bool
    {
        return (string) ${{ variable }}->getAttribute('user_id') === (string) $user->getAuthIdentifier();
    }
}
PHP,

            'test.feature' => <<<'PHP'
<?php

declare(strict_types=1);

namespace {{ namespace }};

use Tests\TestCase;

class {{ class }} extends TestCase
{
    public function test_the_home_page_answers(): void
    {
        $this->assertSame(200, $this->get('/')->getStatusCode());
    }
}
PHP,

            'test.unit' => <<<'PHP'
<?php

declare(strict_types=1);

namespace {{ namespace }};

use PHPUnit\Framework\TestCase;

class {{ class }} extends TestCase
{
    public function test_example(): void
    {
        $this->assertSame(4, array_sum([2, 2]));
    }
}
PHP,

            'command' => <<<'PHP'
<?php

declare(strict_types=1);

namespace {{ namespace }};

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;

class {{ class }} extends Command
{
    protected string $name = '{{ command }}';

    protected string $description = 'Describe what this command does';

    public function handle(Input $input, Output $output): int
    {
        $output->success('Done.');

        return 0;
    }
}
PHP,

            'factory' => <<<'PHP'
<?php

declare(strict_types=1);

namespace {{ namespace }};

use App\Models\{{ model }};
use Exora\Database\Factory;

/**
 * {{ class }}::new()->createMany(10);
 *
 * @extends Factory<{{ model }}>
 */
class {{ class }} extends Factory
{
    protected string $model = {{ model }}::class;

    public function definition(): array
    {
        return [
            'name' => $this->name(),
        ];
    }
}
PHP,

            'notification' => <<<'PHP'
<?php

declare(strict_types=1);

namespace {{ namespace }};

use Exora\Mail\Message;
use Exora\Notification\Notification;

/**
 * Add "implements \Exora\Notification\ShouldQueue" to send it from the queue.
 */
class {{ class }} extends Notification
{
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): Message
    {
        return Message::to()
            ->subject('{{ class }}')
            ->text('Write the message here.');
    }
}
PHP,

            'notifications.table' => <<<'PHP'
<?php

declare(strict_types=1);

use Exora\Database\Migrations\Migration;
use Exora\Database\Schema;
use Exora\Database\Schema\Blueprint;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table): void {
            $table->id();
            $table->string('notifiable_type');
            $table->string('notifiable_id', 64);
            $table->string('type');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at');
            $table->index(['notifiable_type', 'notifiable_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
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
