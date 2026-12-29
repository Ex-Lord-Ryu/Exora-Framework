<?php

declare(strict_types=1);

namespace Exora\Tests\Redis;

use Exora\Cache\RedisStore;
use Exora\Core\Container\Container;
use Exora\Queue\Job;
use Exora\Queue\QueueManager;
use Exora\Queue\RedisDriver;
use Exora\Redis\Client;
use Exora\Redis\RedisException;
use Exora\Session\RedisSessionStore;
use PHPUnit\Framework\TestCase;

class Note extends Job
{
    public int $tries = 2;

    private string $text;

    public function __construct(string $text = '')
    {
        $this->text = $text;
    }

    public function text(): string
    {
        return $this->text;
    }

    public function handle(): void
    {
    }
}

/**
 * Against a real server, named by EXORA_TEST_REDIS, for example
 * {"host":"127.0.0.1","port":6379}. Only keys starting with a prefix of its own
 * are touched, and removed afterwards.
 */
class RedisTest extends TestCase
{
    private Client $redis;

    private string $prefix;

    protected function setUp(): void
    {
        $this->prefix = 'exora-test-' . bin2hex(random_bytes(6)) . ':';
        $this->redis = $this->client($this->prefix);
    }

    protected function tearDown(): void
    {
        if (isset($this->redis)) {
            foreach ((array) $this->redis->command('KEYS', $this->prefix . '*') as $key) {
                $this->redis->command('DEL', (string) $key);
            }
        }
    }

    public function test_any_bytes_come_back_and_errors_do_not_break_the_connection(): void
    {
        $value = "a\r\nDEL x\0\xff" . str_repeat('z', 100000);
        $this->redis->command('SET', $this->prefix . 'v', $value);
        $this->assertSame($value, $this->redis->command('GET', $this->prefix . 'v'));
        $this->assertNull($this->redis->command('GET', $this->prefix . 'none'));

        try {
            $this->redis->command('INCR', $this->prefix . 'v');
            $this->fail('No error for adding to text.');
        } catch (RedisException $e) {
            $this->assertStringContainsString('not an integer', $e->getMessage());
        }

        $this->assertSame('PONG', $this->redis->command('PING'));
        $this->redis->disconnect();
        $this->assertSame('PONG', $this->redis->command('PING'));
    }

    public function test_an_absent_server_and_a_wrong_password_are_reported(): void
    {
        foreach ([new Client('127.0.0.1', 1, timeout: 1.0), $this->client($this->prefix, 'wrong-password')] as $client) {
            try {
                $client->command('PING');
                $this->fail('Connected.');
            } catch (RedisException $e) {
                $this->assertStringNotContainsString('wrong-password', $e->getMessage());
            }
        }
    }

    public function test_the_cache(): void
    {
        $cache = new RedisStore($this->redis);
        $other = new RedisSessionStore($this->redis);
        $other->write('abc', ['user' => 1], 10);

        $this->assertNull($cache->get('k'));
        $cache->put('k', ['a' => 1.5, 'b' => false]);
        $this->assertSame(['a' => 1.5, 'b' => false], $cache->get('k'));
        $cache->put('text', '42');
        $this->assertSame('42', $cache->get('text'));
        $this->assertSame(43, $cache->increment('text'));
        $this->assertSame(3, $cache->increment('n', 3));
        $this->assertSame(1, $cache->increment('n', -2));

        $this->assertTrue($cache->add('lock', 'me', 60));
        $this->assertFalse($cache->add('lock', 'you', 60));
        $this->assertSame('me', $cache->get('lock'));

        $cache->put('brief', 'x', 60);
        $this->assertGreaterThan(0, $this->redis->command('TTL', $this->prefix . 'cache:brief'));
        $cache->put('brief', 'x', 0);
        $this->assertFalse($cache->has('brief'));

        $cache->flush();
        $this->assertNull($cache->get('k'));
        $this->assertSame(['user' => 1], $other->read('abc'), 'Flushing the cache ended a session.');
    }

    public function test_sessions(): void
    {
        $sessions = new RedisSessionStore($this->redis, 30);
        $this->assertSame([], $sessions->read('secret-id'));
        $sessions->write('secret-id', ['name' => 'Budi'], 30);
        $this->assertSame(['name' => 'Budi'], $sessions->read('secret-id'));

        $keys = (array) $this->redis->command('KEYS', $this->prefix . '*');
        $this->assertStringNotContainsString('secret-id', implode('', $keys));
        $this->assertGreaterThan(1700, $this->redis->command('TTL', (string) $keys[0]));

        $sessions->destroy('secret-id');
        $this->assertSame([], $sessions->read('secret-id'));
    }

    public function test_jobs_are_handed_out_once_and_retried(): void
    {
        $queue = new RedisDriver($this->redis);
        $queue->push(new Note('first'));
        $queue->push(new Note('later'), delay: 3600);
        $queue->push(new Note('elsewhere'), 'mail');
        $this->assertSame(3, $queue->size());
        $this->assertSame(2, $queue->size('default'));

        $record = $queue->pop();
        $this->assertNotNull($record);
        $this->assertInstanceOf(Note::class, $record->job);
        $this->assertSame('first', $record->job->text());
        $this->assertSame(1, $record->attempts);
        // Reserved, and the other one is not due yet.
        $this->assertNull($queue->pop());

        $queue->release($record);
        $again = $queue->pop();
        $this->assertSame([$record->id, 2], [$again?->id, $again?->attempts]);

        $this->assertNotNull($again);
        $queue->fail($again, new \RuntimeException('boom'));
        $this->assertSame(2, $queue->size());

        $failed = $queue->failedJobs();
        $this->assertCount(1, $failed);
        $this->assertInstanceOf(Note::class, $failed[0]->job);
        $this->assertTrue($queue->forgetFailed($failed[0]->id));
        $this->assertSame(0, $queue->clearFailed());

        $mail = $queue->pop('mail');
        $this->assertNotNull($mail);
        $queue->delete($mail);
        $this->assertSame(1, $queue->size());
    }

    public function test_the_job_of_a_dead_worker_and_a_delayed_job_come_back(): void
    {
        $queue = new RedisDriver($this->redis, retryAfter: 0);
        $lost = new Note('lost');
        $lost->timeout = 0;
        $queue->push($lost);
        $first = $queue->pop();
        $this->assertSame([$first?->id, 2], [($second = $queue->pop())?->id, $second?->attempts]);
        $this->assertNotNull($second);
        $queue->delete($second);

        $queue->push(new Note('soon'), delay: 1);
        $this->assertNull($queue->pop());
        sleep(2);
        $this->assertNotNull($queue->pop());
    }

    public function test_a_job_with_a_longer_timeout_stays_reserved(): void
    {
        $queue = new RedisDriver($this->redis, retryAfter: 0);
        $queue->push(new Note('slow'));

        $this->assertNotNull($queue->pop());
        // Its timeout (60s) has not passed, so no other worker may take it.
        $this->assertNull($queue->pop());
    }

    public function test_the_queue_manager_uses_it_when_configured(): void
    {
        $container = new Container();
        $container->instance(Client::class, $this->redis);
        $queue = new QueueManager($container, ['default' => 'redis', 'connections' => ['redis' => ['driver' => 'redis']]]);

        $this->assertInstanceOf(RedisDriver::class, $queue->driver());
        $queue->dispatch(new Note('run me'));
        $this->assertSame(1, $queue->work(once: true));
        $this->assertSame(0, $queue->size());
    }

    private function client(string $prefix, ?string $password = null): Client
    {
        $config = json_decode((string) getenv('EXORA_TEST_REDIS'), true);

        if (!is_array($config)) {
            $this->markTestSkipped('EXORA_TEST_REDIS is not set.');
        }

        return new Client(
            (string) ($config['host'] ?? '127.0.0.1'),
            (int) ($config['port'] ?? 6379),
            $password ?? (string) ($config['password'] ?? ''),
            prefix: $prefix,
        );
    }
}
