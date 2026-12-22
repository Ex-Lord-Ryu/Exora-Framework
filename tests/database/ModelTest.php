<?php

declare(strict_types=1);

namespace Exora\Tests\Database;

use Exora\Core\Support\Collection;
use Exora\Database\Connection;
use Exora\Database\DatabaseManager;
use Exora\Database\Orm\LazyLoadingViolationException;
use Exora\Database\Orm\MassAssignmentException;
use Exora\Database\Orm\Model;
use Exora\Database\Orm\ModelCollection;
use Exora\Database\Orm\ModelNotFoundException;
use Exora\Database\Orm\SoftDeletes;

/**
 * @property string $name
 * @property string|null $email
 * @property int $age
 * @property string $status
 * @property bool $is_admin
 * @property array<string, mixed>|null $meta
 * @property-read ModelCollection $posts
 * @property-read Profile|null $profile
 * @property-read ModelCollection $roles
 */
class User extends Model
{
    protected string $table = 'users';

    /** @var list<string> */
    protected array $fillable = ['name', 'email', 'age', 'status', 'meta', 'is_admin'];

    /** @var array<string, string> */
    protected array $casts = [
        'age' => 'int',
        'is_admin' => 'boolean',
        'meta' => 'array',
    ];

    public function posts(): \Exora\Database\Orm\Relations\HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function profile(): \Exora\Database\Orm\Relations\HasOne
    {
        return $this->hasOne(Profile::class);
    }

    public function roles(): \Exora\Database\Orm\Relations\BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }
}

/**
 * @property int $user_id
 * @property string $title
 * @property int $views
 * @property-read User|null $user
 * @property-read ModelCollection $tags
 */
class Post extends Model
{
    protected string $table = 'posts';

    /** @var list<string> */
    protected array $fillable = ['user_id', 'title', 'views'];

    public function user(): \Exora\Database\Orm\Relations\BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tags(): \Exora\Database\Orm\Relations\BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }
}

/**
 * @property int $user_id
 * @property string|null $bio
 */
class Profile extends Model
{
    protected string $table = 'profiles';

    /** @var list<string> */
    protected array $fillable = ['user_id', 'bio'];
}

/**
 * @property string $name
 */
class Role extends Model
{
    protected string $table = 'roles';

    /** @var list<string> */
    protected array $fillable = ['name'];
}

/**
 * @property string $name
 */
class Tag extends Model
{
    protected string $table = 'tags';

    /** @var list<string> */
    protected array $fillable = ['name'];
}

/**
 * @property string $title
 * @property string|null $deleted_at
 */
class SoftPost extends Model
{
    use SoftDeletes;

    protected string $table = 'soft_posts';

    /** @var list<string> */
    protected array $fillable = ['title'];
}

class ModelTest extends \PHPUnit\Framework\TestCase
{
    protected Connection $connection;

    protected DatabaseManager $manager;

    protected function setUp(): void
    {
        $this->manager = new DatabaseManager([
            'default' => 'test',
            'connections' => ['test' => ['driver' => 'sqlite', 'database' => ':memory:']],
        ]);

        $this->connection = $this->manager->connection();
        Model::setConnectionResolver($this->manager);
        Model::preventLazyLoading(false);
        \Exora\Database\DB::setManager($this->manager);
        \Exora\Database\Schema::setManager($this->manager);

        $schema = $this->connection->getSchemaBuilder();

        $schema->create('users', function ($t): void {
            $t->id();
            $t->string('name');
            $t->string('email')->nullable();
            $t->integer('age')->default(0);
            $t->string('status')->default('active');
            $t->boolean('is_admin')->default(false);
            $t->json('meta')->nullable();
            $t->timestamps();
        });

        $schema->create('posts', function ($t): void {
            $t->id();
            $t->foreignId('user_id');
            $t->string('title');
            $t->integer('views')->default(0);
            $t->timestamps();
        });

        $schema->create('profiles', function ($t): void {
            $t->id();
            $t->foreignId('user_id');
            $t->string('bio')->nullable();
            $t->timestamps();
        });

        $schema->create('roles', function ($t): void {
            $t->id();
            $t->string('name');
            $t->timestamps();
        });

        $schema->create('role_user', function ($t): void {
            $t->foreignId('role_id');
            $t->foreignId('user_id');
        });

        $schema->create('tags', function ($t): void {
            $t->id();
            $t->string('name');
            $t->timestamps();
        });

        $schema->create('post_tag', function ($t): void {
            $t->foreignId('post_id');
            $t->foreignId('tag_id');
        });

        $schema->create('soft_posts', function ($t): void {
            $t->id();
            $t->string('title');
            $t->timestamp('deleted_at')->nullable();
            $t->timestamps();
        });
    }

    protected function seedUsers(): void
    {
        User::create(['name' => 'Alice', 'email' => 'alice@test.test', 'age' => 30, 'meta' => ['lang' => 'id']]);
        User::create(['name' => 'Bob', 'email' => 'bob@test.test', 'age' => 25]);
        User::create(['name' => 'Carol', 'email' => null, 'age' => 35]);
    }

    public function test_create_find_update_save_and_delete(): void
    {
        $this->seedUsers();

        $user = User::find(1);
        $this->assertInstanceOf(User::class, $user);
        $this->assertSame('Alice', $user->name);
        $this->assertSame(30, $user->age);
        $this->assertSame(['lang' => 'id'], $user->meta);

        $user->name = 'Alicia';
        $this->assertTrue($user->isDirty('name'));
        $this->assertSame(['name' => 'Alicia'], $user->getDirty());
        $this->assertTrue($user->save());
        $this->assertFalse($user->isDirty());
        $this->assertSame('Alicia', User::find(1)?->name);

        $this->assertTrue($user->update(['age' => 31]));
        $this->assertSame(31, User::find(1)->age ?? null);

        $this->assertTrue($user->delete());
        $this->assertNull(User::find(1));
        $this->assertSame(2, User::query()->count());
    }

    public function test_save_without_changes_executes_no_update(): void
    {
        $this->seedUsers();
        $user = User::find(1);
        $this->assertNotNull($user);

        $this->connection->flushQueryLog();
        $this->connection->enableQueryLog();
        $this->assertTrue($user->save());
        $this->assertSame([], $this->connection->getQueryLog());
    }

    public function test_mass_assignment_protection_and_force_fill(): void
    {
        $this->expectException(MassAssignmentException::class);
        User::create(['name' => 'X', 'not_fillable' => 'y']);
    }

    public function test_force_fill_and_array_access(): void
    {
        $user = new User();
        $user->forceFill(['name' => 'Raw', 'secret' => 'ok']);
        $this->assertSame('ok', $user['secret']);
        $user['name'] = 'Changed';
        $this->assertSame('Changed', $user->name);
        $this->assertTrue(isset($user['name']));
        unset($user['name']);
        $this->assertNull($user->name);
    }

    public function test_find_or_fail_throws(): void
    {
        $this->expectException(ModelNotFoundException::class);
        User::findOrFail(999);
    }

    public function test_casts_and_serialization(): void
    {
        $user = User::create(['name' => 'Cast', 'age' => '42', 'is_admin' => 1, 'meta' => ['a' => 1]]);
        $fresh = User::findOrFail($user->getKey());

        $this->assertSame(42, $fresh->age);
        $this->assertTrue($fresh->is_admin);
        $this->assertSame(['a' => 1], $fresh->meta);

        $array = $fresh->toArray();
        $this->assertSame('Cast', $array['name']);
        $this->assertSame(['a' => 1], $array['meta']);
        $this->assertSame($array, $fresh->jsonSerialize());
    }

    public function test_relations_lazy_and_eager_loading(): void
    {
        $this->seedUsers();
        Post::create(['user_id' => 1, 'title' => 'A1']);
        Post::create(['user_id' => 1, 'title' => 'A2']);
        Post::create(['user_id' => 2, 'title' => 'B1']);
        Profile::create(['user_id' => 1, 'bio' => 'Alice bio']);

        $alice = User::findOrFail(1);
        $this->assertCount(2, $alice->posts);
        $this->assertInstanceOf(ModelCollection::class, $alice->posts);
        $this->assertSame('Alice bio', $alice->profile?->bio);

        $users = User::query()->with(['posts', 'profile'])->orderBy('id')->get();
        $this->assertCount(3, $users);

        /** @var list<User> $list */
        $list = $users->models();
        $this->assertTrue($list[0]->relationLoaded('posts'));
        $this->assertCount(2, $list[0]->posts);
        $this->assertCount(1, $list[1]->posts);
        $this->assertCount(0, $list[2]->posts);
        $this->assertSame('Alice bio', $list[0]->profile?->bio);
        $this->assertNull($list[1]->profile);

        $post = Post::query()->with('user')->findOrFail(1);
        $postUser = $post->getAttribute('user');
        $this->assertInstanceOf(User::class, $postUser);
        $this->assertSame('Alice', $postUser->name);
    }

    public function test_lazy_loading_collection_prevents_n_plus_one(): void
    {
        $this->seedUsers();
        Post::create(['user_id' => 1, 'title' => 'A1']);
        Post::create(['user_id' => 2, 'title' => 'B1']);
        Post::create(['user_id' => 3, 'title' => 'C1']);

        $users = User::query()->orderBy('id')->get();

        $this->connection->flushQueryLog();
        $this->connection->enableQueryLog();

        foreach ($users as $user) {
            $this->assertCount(1, $user->posts);
        }

        // One query for the whole collection, not one per model.
        $this->assertCount(1, $this->connection->getQueryLog());
    }

    public function test_nested_eager_loading(): void
    {
        $this->seedUsers();
        Post::create(['user_id' => 1, 'title' => 'A1']);

        $users = User::query()->with('posts.user')->get();
        /** @var list<User> $list */
        $list = $users->models();

        $this->assertTrue($list[0]->relationLoaded('posts'));
        $posts = $list[0]->posts;
        $this->assertInstanceOf(ModelCollection::class, $posts);
        /** @var list<Post> $postModels */
        $postModels = $posts->models();
        $post = $postModels[0];
        $this->assertTrue($post->relationLoaded('user'));
        $this->assertSame('Alice', $post->user?->name);
    }

    public function test_prevent_lazy_loading_throws(): void
    {
        $this->seedUsers();
        Post::create(['user_id' => 1, 'title' => 'A1']);

        Model::preventLazyLoading(true);

        try {
            $user = User::findOrFail(1);
            $user->getAttribute('posts');
            $this->fail('Expected LazyLoadingViolationException');
        } catch (LazyLoadingViolationException $e) {
            $this->assertStringContainsString('lazy load [posts]', $e->getMessage());
        } finally {
            Model::preventLazyLoading(false);
        }
    }

    public function test_belongs_to_many_attach_sync_and_eager_load(): void
    {
        $this->seedUsers();
        $admin = Role::create(['name' => 'admin']);
        $editor = Role::create(['name' => 'editor']);

        $alice = User::findOrFail(1);
        $alice->roles()->attach([$admin->getKey(), $editor->getKey()]);
        $bob = User::findOrFail(2);
        $bob->roles()->attach($admin->getKey());

        $roles = $alice->roles;
        $this->assertCount(2, $roles);
        $names = $roles->pluck('name');
        sort($names);
        $this->assertSame(['admin', 'editor'], $names);

        $users = User::query()->with('roles')->orderBy('id')->get();
        /** @var list<User> $list */
        $list = $users->models();
        $this->assertCount(2, $list[0]->roles);
        $this->assertCount(1, $list[1]->roles);
        $this->assertCount(0, $list[2]->roles);

        $result = $alice->roles()->sync([$admin->getKey()]);
        $this->assertSame([(string) $editor->getKey()], $result['detached']);
        $freshAlice = $alice->fresh();
        $this->assertNotNull($freshAlice);
        $this->assertCount(1, $freshAlice->roles);

        $alice->roles()->detach();
        $this->assertCount(0, User::findOrFail(1)->roles);
    }

    public function test_paginate_and_chunk_on_models(): void
    {
        for ($i = 1; $i <= 7; $i++) {
            User::create(['name' => "User {$i}", 'age' => $i]);
        }

        $page = User::query()->orderBy('id')->paginate(3, 2);
        $this->assertSame(7, $page->total());
        $this->assertSame(3, $page->lastPage());
        $this->assertCount(3, $page->items());
        $this->assertSame('User 4', $page->items()[0]->name);
        $array = $page->toArray();
        $this->assertSame('User 4', $array['data'][0]['name']);
        $this->assertSame(7, $array['meta']['total']);

        $collected = [];
        $ok = User::query()->chunk(3, function (ModelCollection $users) use (&$collected): void {
            foreach ($users as $user) {
                $collected[] = $user->name;
            }
        });
        $this->assertTrue($ok);
        $this->assertCount(7, $collected);
        $this->assertSame('User 1', $collected[0]);

        $cursor = [];
        foreach (User::query()->orderBy('id')->cursor() as $user) {
            $cursor[] = $user->getAttribute('name');
        }
        $this->assertCount(7, $cursor);
    }

    public function test_soft_deletes(): void
    {
        $a = SoftPost::create(['title' => 'A']);
        $b = SoftPost::create(['title' => 'B']);

        $this->assertTrue($a->delete());
        $this->assertSame(1, SoftPost::query()->count());
        $this->assertSame(2, SoftPost::withTrashed()->count());
        $this->assertSame(1, SoftPost::onlyTrashed()->count());
        $this->assertTrue($a->trashed());

        $trashed = SoftPost::onlyTrashed()->first();
        $this->assertInstanceOf(SoftPost::class, $trashed);
        $this->assertTrue($trashed->restore());
        $this->assertSame(2, SoftPost::query()->count());

        $b->forceDelete();
        $this->assertSame(1, SoftPost::withTrashed()->count());
    }

    public function test_collection_helpers_on_models(): void
    {
        $this->seedUsers();
        $users = User::query()->orderBy('id')->get();

        $this->assertInstanceOf(Collection::class, $users);
        $this->assertSame(['Alice', 'Bob', 'Carol'], $users->pluck('name'));
        $this->assertSame([1 => 'Alice', 2 => 'Bob', 3 => 'Carol'], $users->pluck('name', 'id'));

        $names = $users->map(fn (User $u): string => strtoupper((string) $u->getAttribute('name')))->values();
        $this->assertSame(['ALICE', 'BOB', 'CAROL'], $names);

        $json = json_encode($users, JSON_THROW_ON_ERROR);
        $decoded = json_decode($json, true);
        $this->assertSame('Alice', $decoded[0]['name']);
    }

    public function test_query_scopes_through_model_and_refresh(): void
    {
        $this->seedUsers();

        $adults = User::query()->where('age', '>=', 30)->orderBy('age')->get();
        $this->assertSame(['Alice', 'Carol'], $adults->pluck('name'));

        $user = User::findOrFail(1);
        $this->connection->table('users')->where('id', 1)->update(['name' => 'Externally Changed']);
        $this->assertSame('Alice', $user->name);
        $user->refresh();
        $this->assertSame('Externally Changed', $user->name);
    }

    public function test_destroy_and_update_via_query(): void
    {
        $this->seedUsers();

        $this->assertSame(1, User::destroy(3));
        $this->assertSame(2, User::query()->count());

        $updated = User::query()->where('status', 'active')->update(['status' => 'inactive']);
        $this->assertSame(2, $updated);
        $this->assertSame(2, User::query()->where('status', 'inactive')->count());
    }
}
