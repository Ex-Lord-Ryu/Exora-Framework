<?php

declare(strict_types=1);

namespace Exora\Tests\Notification;

use Exora\Console\Commands\MakeNotificationCommand;
use Exora\Console\Commands\NotificationTableCommand;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Application;
use Exora\Core\DefaultProviders;
use Exora\Database\DB;
use Exora\Database\Migrations\Migrator;
use Exora\Database\Orm\Model;
use Exora\Database\Schema;
use Exora\Database\Schema\Blueprint;
use Exora\Http\Client\Http;
use Exora\Mail\Message;
use Exora\Notification\DatabaseNotifications;
use Exora\Notification\Notification;
use Exora\Notification\NotificationException;
use Exora\Notification\Notify;
use Exora\Notification\ShouldQueue;
use Exora\Queue\QueueManager;
use PHPUnit\Framework\TestCase;

class Person extends Model
{
    protected string $table = 'people';

    protected bool $timestamps = false;
}

class Shipped extends Notification
{
    /**
     * @param list<string> $channels
     */
    public function __construct(public string $order, public array $channels = ['mail', 'database'])
    {
    }

    public function via(object $notifiable): array
    {
        return $this->channels;
    }

    public function toMail(object $notifiable): Message
    {
        return Message::to()->subject("Order {$this->order}")->text('On its way.');
    }

    public function toDatabase(object $notifiable): array
    {
        return ['order' => $this->order];
    }

    public function toWebhook(object $notifiable): array
    {
        return ['text' => "Order {$this->order}"];
    }

    public function webhookUrl(object $notifiable): string
    {
        return 'https://chat.test/hook';
    }
}

class ShippedLater extends Shipped implements ShouldQueue
{
}

class NotificationTest extends TestCase
{
    private string $base;

    private Application $app;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/exora-notify-' . bin2hex(random_bytes(6));
        mkdir($this->base . '/config', 0777, true);
        mkdir($this->base . '/database/migrations', 0777, true);
        file_put_contents($this->base . '/config/database.php', "<?php\n\nreturn ['default' => 'sqlite', 'connections' => ['sqlite' => ['driver' => 'sqlite', 'database' => ':memory:']]];\n");
        file_put_contents($this->base . '/config/app.php', "<?php\n\nreturn ['env' => 'testing'];\n");
        file_put_contents($this->base . '/config/mail.php', "<?php\n\nreturn ['driver' => 'log', 'from' => ['address' => 'app@example.test', 'name' => 'App']];\n");
        file_put_contents($this->base . '/config/queue.php', "<?php\n\nreturn ['default' => 'database'];\n");

        $this->app = new Application($this->base);
        $this->app->registerProviders(DefaultProviders::all());
        $this->app->bootstrap();

        $this->command(new NotificationTableCommand());
        $db = $this->app->make(\Exora\Database\DatabaseManager::class);
        $this->assertInstanceOf(\Exora\Database\DatabaseManager::class, $db);
        (new Migrator($db->connection(), $this->base . '/database/migrations'))->run();
        Schema::create('people', function (Blueprint $table): void {
            $table->id();
            $table->string('email');
            $table->string('password');
        });
        (require dirname(__DIR__, 2) . '/skeleton/database/migrations/2026_12_23_000000_create_jobs_table.php')->up();
        DB::table('people')->insert(['email' => 'ani@example.test', 'password' => 'HASH-SECRET']);
        DB::table('people')->insert(['email' => 'budi@example.test', 'password' => 'HASH-SECRET']);
    }

    protected function tearDown(): void
    {
        Http::reset();
        Notify::reset();
        DB::setManager(null);
        Schema::setManager(null);
        Model::setConnectionResolver(null);
        Application::setInstance(null);
        gc_collect_cycles();
        $this->delete($this->base);
    }

    public function test_mail_database_and_webhook_are_sent(): void
    {
        $fake = Http::fake();
        $ani = $this->person(1);

        notify($ani, new Shipped('A-1', ['mail', 'database', 'webhook']));

        $log = implode('', array_map(static fn (string $file): string => (string) file_get_contents($file), glob($this->base . '/storage/logs/*') ?: []));
        $this->assertStringContainsString('ani@example.test', $log);
        $this->assertStringContainsString('Order A-1', $log);
        $this->assertSame('{"text":"Order A-1"}', $fake->sent()[0]['body']);

        $store = new DatabaseNotifications();
        $this->assertSame(1, $store->unreadCount($ani));
        $this->assertSame(['order' => 'A-1'], $store->for($ani)[0]['data']);
    }

    public function test_nobody_reads_or_marks_another_persons_notifications(): void
    {
        [$ani, $budi] = [$this->person(1), $this->person(2)];
        notify([$ani, $budi], new Shipped('A-2', ['database']));
        $store = new DatabaseNotifications();
        $mine = $store->for($ani)[0]['id'];

        $store->markAsRead($budi, $mine);
        $this->assertSame(1, $store->unreadCount($ani));
        $this->assertCount(1, $store->for($budi));

        $store->markAsRead($ani, $mine);
        $this->assertSame(0, $store->unreadCount($ani));
        $this->assertSame([], $store->for($ani, unreadOnly: true));
        $this->assertSame(1, $store->unreadCount($budi));
    }

    public function test_one_failing_channel_does_not_stop_the_others(): void
    {
        Http::fake(['*' => 500]);

        try {
            notify($this->person(1), new Shipped('A-3', ['webhook', 'database']));
            $this->fail('The failure was swallowed.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('500', $e->getMessage());
        }

        $this->assertSame(1, (new DatabaseNotifications())->unreadCount($this->person(1)));

        $this->expectException(NotificationException::class);
        notify($this->person(1), new Shipped('A-4', ['pigeon']));
    }

    public function test_a_queued_notification_stores_no_copy_of_the_person(): void
    {
        notify($this->person(1), new ShippedLater('A-5', ['database']));
        $store = new DatabaseNotifications();
        $this->assertSame(0, $store->unreadCount($this->person(1)));

        $payload = (string) ((array) DB::table('jobs')->first())['payload'];
        $decoded = base64_decode($payload, true);
        $this->assertStringNotContainsString('HASH-SECRET', $payload . ($decoded === false ? '' : $decoded));

        $queue = $this->app->make(QueueManager::class);
        $this->assertInstanceOf(QueueManager::class, $queue);
        $queue->work(maxJobs: 1, once: true);
        $this->assertSame(1, $store->unreadCount($this->person(1)));

        // Gone before the worker runs: nothing happens.
        notify($this->person(2), new ShippedLater('A-6', ['database']));
        DB::table('people')->where('id', '=', 2)->delete();
        $queue->work(maxJobs: 1, once: true);
        $this->assertSame(1, (int) DB::table('notifications')->count());
        $this->assertSame(0, $queue->size());
    }

    public function test_the_fake_only_remembers_and_the_generator_writes_a_class(): void
    {
        Notify::fake();
        notify($this->person(1), new Shipped('A-7'));
        $this->assertCount(1, Notify::sent(Shipped::class));
        $this->assertSame([], Notify::sent(ShippedLater::class));
        $this->assertSame(0, (int) DB::table('notifications')->count());

        $this->command(new MakeNotificationCommand(), 'WelcomeAboard');
        require $this->base . '/app/Notifications/WelcomeAboard.php';
        /** @var class-string<Notification> $class */
        $class = 'App\\Notifications\\WelcomeAboard';
        $notification = new $class();
        $this->assertSame(['mail'], $notification->via($this->person(1)));
        $this->assertSame([], $notification->toMail($this->person(1))->to);
    }

    private function person(int $id): Person
    {
        return Person::findOrFail($id);
    }

    private function command(\Exora\Console\Command $command, string ...$arguments): void
    {
        $stream = fopen('php://memory', 'r+b');
        $this->assertNotFalse($stream);
        $this->assertSame(0, $command->handle(new Input(array_values(['exora', ...$arguments])), new Output($stream)));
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
