<?php

declare(strict_types=1);

namespace Exora\Tests\Database;

use Exora\Ai\AiRequest;
use Exora\Ai\Http\HttpClient;
use Exora\Ai\Message;
use Exora\Ai\Provider\AnthropicProvider;
use Exora\Ai\Provider\OpenAiCompatibleProvider;
use Exora\Ai\ProviderException;
use Exora\Cache\CacheManager;
use Exora\Core\Container\Container;
use Exora\Database\DatabaseManager;
use Exora\Database\Orm\Model;
use Exora\Excel\Excel;
use Exora\Queue\Job;
use Exora\Queue\QueueManager;
use Exora\Queue\SyncDriver;
use PHPUnit\Framework\TestCase;

class AuditRole extends Model
{
    protected string $table = 'roles';

    protected bool $timestamps = false;

    /** @var list<string> */
    protected array $fillable = ['name'];
}

class AuditPerson extends Model
{
    protected string $table = 'people';

    protected bool $timestamps = false;

    public function roles(): \Exora\Database\Orm\Relations\BelongsToMany
    {
        return $this->belongsToMany(AuditRole::class, 'person_role', 'person_id', 'role_id');
    }
}

class BrokenStream implements HttpClient
{
    public function postJson(string $url, array $payload, array $headers = [], int $timeout = 60): array
    {
        return [];
    }

    public function postJsonStream(string $url, array $payload, array $headers = [], int $timeout = 120): iterable
    {
        yield ['type' => 'error', 'error' => ['message' => 'overloaded']];
    }
}

class LockedJob extends Job
{
    public function handle(): void
    {
    }
}

class AuditHighMoreTest extends TestCase
{
    public function test_a_related_model_can_be_saved(): void
    {
        $manager = new DatabaseManager(['default' => 'sqlite', 'connections' => ['sqlite' => ['driver' => 'sqlite', 'database' => ':memory:']]]);
        Model::setConnectionResolver($manager);
        $db = $manager->connection();
        $db->statement('create table people (id integer primary key)');
        $db->statement('create table roles (id integer primary key, name text)');
        $db->statement('create table person_role (person_id integer, role_id integer)');
        $db->table('people')->insert(['id' => 1]);
        $db->table('roles')->insert(['id' => 1, 'name' => 'old']);
        $db->table('person_role')->insert(['person_id' => 1, 'role_id' => 1]);

        $role = AuditPerson::query()->findOrFail(1)->getAttribute('roles')->models()[0];
        $this->assertSame(1, $role->toArray()['pivot']['person_id']);
        $role->setAttribute('name', 'new');
        $role->save();

        $this->assertSame('new', $db->table('roles')->value('name'));
    }

    public function test_an_error_inside_a_stream_is_thrown(): void
    {
        $request = new AiRequest(messages: [Message::user('hi')]);

        foreach ([new AnthropicProvider(new BrokenStream(), 'k'), new OpenAiCompatibleProvider(new BrokenStream(), 'k')] as $provider) {
            try {
                iterator_to_array($provider->stream($request));
                $this->fail($provider::class);
            } catch (ProviderException $e) {
                $this->assertStringContainsString('overloaded', $e->getMessage());
            }
        }
    }

    public function test_the_sync_queue_releases_the_scheduler_lock(): void
    {
        $cache = new CacheManager(new \Exora\Cache\ArrayStore());
        $container = new Container();
        $container->instance(CacheManager::class, $cache);
        $job = new LockedJob();
        $job->lockKey = 'lock';
        $cache->add('lock', 1, 60);

        (new QueueManager($container, [], new SyncDriver()))->dispatch($job);

        $this->assertNull($cache->get('lock'));
    }

    public function test_a_total_over_decimal_text_is_a_number(): void
    {
        $path = sys_get_temp_dir() . '/exora-total-' . uniqid() . '.xlsx';
        Excel::make()->sheet('A', [['price' => '10.50'], ['price' => '4.50']], ['price' => 'Price'])->totals(['price' => 'sum'])->save($path);
        $values = array_column(iterator_to_array(Excel::read($path)), 'price');
        unlink($path);

        $this->assertSame(10.5, $values[0]);
    }
}
