<?php

declare(strict_types=1);

namespace Exora\Database\Orm;

use ArrayAccess;
use DateTimeInterface;
use Exora\Core\Application;
use Exora\Core\Support\Date;
use Exora\Core\Support\Str;
use Exora\Database\Connection;
use Exora\Database\DatabaseManager;
use Exora\Database\Orm\Relations\BelongsTo;
use Exora\Database\Orm\Relations\BelongsToMany;
use Exora\Database\Orm\Relations\HasMany;
use Exora\Database\Orm\Relations\HasOne;
use Exora\Database\Orm\Relations\Relation;
use JsonSerializable;

/**
 * Active Record model.
 *
 * @implements ArrayAccess<string, mixed>
 * @method static static firstOrNew(array<string, mixed> $attributes, array<string, mixed> $values = [])
 * @method static static firstOrCreate(array<string, mixed> $attributes, array<string, mixed> $values = [])
 * @method static static updateOrCreate(array<string, mixed> $attributes, array<string, mixed> $values = [])
 * @phpstan-consistent-constructor
 */
abstract class Model implements ArrayAccess, JsonSerializable
{
    use HasEvents;

    protected string $table = '';

    /** @var list<string> */
    protected array $hidden = [];

    protected string $primaryKey = 'id';

    protected bool $incrementing = true;

    protected string $keyType = 'int';

    /** @var list<string> */
    protected array $fillable = [];

    /** @var array<string, string> */
    protected array $casts = [];

    protected bool $timestamps = true;

    protected string $createdAt = 'created_at';

    protected string $updatedAt = 'updated_at';

    protected ?string $connection = null;

    /** @var array<string, mixed> */
    protected array $attributes = [];

    /** @var array<string, mixed> */
    protected array $original = [];

    /** @var array<string, mixed> */
    protected array $changes = [];

    /** @var array<string, class-string<Model>> */
    private static array $morphMap = [];

    /** @var array<string, mixed> */
    protected array $relations = [];

    /** @var array<string, bool> relations loaded via with() / eager load */
    protected array $eagerLoaded = [];

    protected bool $exists = false;

    public bool $wasRecentlyCreated = false;

    protected ?RelationContext $relationContext = null;

    protected static ?DatabaseManager $resolver = null;

    protected static bool $preventLazyLoading = false;

    /** @var array<class-string, array<string, mixed>> */
    protected static array $metadata = [];

    // ---------------------------------------------------------------------
    // Static configuration
    // ---------------------------------------------------------------------

    public static function setConnectionResolver(?DatabaseManager $resolver): void
    {
        static::$resolver = $resolver;
    }

    public static function getConnectionResolver(): DatabaseManager
    {
        if (static::$resolver !== null) {
            return static::$resolver;
        }

        $app = Application::getInstance();

        if ($app !== null && $app->has(DatabaseManager::class)) {
            $manager = $app->make(DatabaseManager::class);

            if ($manager instanceof DatabaseManager) {
                return $manager;
            }
        }

        throw new \RuntimeException('Model has no database connection resolver. Register DatabaseServiceProvider or call Model::setConnectionResolver().');
    }

    /**
     * Strict mode: throw when a relation is lazily loaded on a standalone model.
     */
    public static function preventLazyLoading(bool $value = true): void
    {
        static::$preventLazyLoading = $value;
    }

    public static function preventsLazyLoading(): bool
    {
        return static::$preventLazyLoading;
    }

    public static function clearMetadata(): void
    {
        static::$metadata = [];
    }

    // ---------------------------------------------------------------------
    // Query entry points
    // ---------------------------------------------------------------------

    public static function query(): ModelQuery
    {
        return (new static())->newQuery();
    }

    public function newQuery(): ModelQuery
    {
        return new ModelQuery($this);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public static function create(array $attributes = []): static
    {
        $model = new static();
        $model->fill($attributes);
        $model->save();

        return $model;
    }

    /**
     * The column a route parameter is looked up in: show(Car $car).
     */
    public function getRouteKeyName(): string
    {
        return $this->getKeyName();
    }

    /**
     * Looks in the primary key, or in $column when one is given.
     */
    public static function find(int|string $id, string $column = ''): ?static
    {
        $model = static::query()->find($id, $column);

        return $model instanceof static ? $model : null;
    }

    public static function findOrFail(int|string $id, string $column = ''): static
    {
        $model = static::find($id, $column);

        if ($model === null) {
            throw new ModelNotFoundException('Model [' . static::class . "] with id [{$id}] was not found.");
        }

        return $model;
    }

    /**
     * @param list<int|string> $ids
     */
    public static function findMany(array $ids): ModelCollection
    {
        return static::query()->whereIn((new static())->getKeyName(), $ids)->get();
    }

    public static function all(): ModelCollection
    {
        return static::query()->get();
    }

    public static function first(): ?static
    {
        $model = static::query()->first();

        return $model instanceof static ? $model : null;
    }

    public static function firstOrFail(): static
    {
        $model = static::first();

        if ($model === null) {
            throw new ModelNotFoundException('Model [' . static::class . '] was not found.');
        }

        return $model;
    }

    /**
     * @param list<int|string>|int|string $ids
     */
    public static function destroy(array|int|string $ids): int
    {
        $ids = is_array($ids) ? $ids : [$ids];
        $deleted = 0;

        foreach (static::query()->whereIn((new static())->getKeyName(), $ids)->get() as $model) {
            if ($model instanceof static && $model->delete()) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * @param array<int, mixed> $arguments
     */
    public static function __callStatic(string $method, array $arguments): mixed
    {
        return (new static())->newQuery()->{$method}(...$arguments);
    }

    // ---------------------------------------------------------------------
    // Metadata (cached per class — Reflection is not needed here)
    // ---------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    protected function meta(): array
    {
        $class = static::class;

        if (!isset(static::$metadata[$class])) {
            static::$metadata[$class] = [
                'table' => $this->table !== '' ? $this->table : Str::plural(Str::snake(static::classBasename())),
                'primaryKey' => $this->primaryKey,
                'incrementing' => $this->incrementing,
                'keyType' => $this->keyType,
                'fillable' => $this->fillable,
                'casts' => $this->casts,
                'timestamps' => $this->timestamps,
                'createdAt' => $this->createdAt,
                'updatedAt' => $this->updatedAt,
                'softDeletes' => method_exists($this, 'trashed'),
                'connection' => $this->connection,
                'hidden' => $this->hidden,
            ];
        }

        return static::$metadata[$class];
    }

    public function getTable(): string
    {
        return (string) $this->meta()['table'];
    }

    public function getKeyName(): string
    {
        return (string) $this->meta()['primaryKey'];
    }

    public function getKeyType(): string
    {
        return (string) $this->meta()['keyType'];
    }

    public function getIncrementing(): bool
    {
        return (bool) $this->meta()['incrementing'];
    }

    public function getConnectionName(): ?string
    {
        $connection = $this->meta()['connection'];

        return is_string($connection) ? $connection : null;
    }

    public function getConnection(): Connection
    {
        return static::getConnectionResolver()->connection($this->getConnectionName());
    }

    public function usesTimestamps(): bool
    {
        return (bool) $this->meta()['timestamps'];
    }

    public function usesSoftDeletes(): bool
    {
        return (bool) $this->meta()['softDeletes'];
    }

    public function getDeletedAtColumn(): string
    {
        return 'deleted_at';
    }

    public function getCreatedAtColumn(): string
    {
        return (string) $this->meta()['createdAt'];
    }

    public function getUpdatedAtColumn(): string
    {
        return (string) $this->meta()['updatedAt'];
    }

    public static function classBasename(): string
    {
        $class = static::class;
        $pos = strrpos($class, '\\');

        return $pos === false ? $class : substr($class, $pos + 1);
    }

    // ---------------------------------------------------------------------
    // Hydration
    // ---------------------------------------------------------------------

    /**
     * @param array<string, mixed> $row
     */
    public static function newFromRow(array $row): static
    {
        $model = new static();
        $model->attributes = $row;
        $model->original = $row;
        $model->exists = true;

        return $model;
    }

    public function hasCast(string $key, string $type): bool
    {
        $casts = $this->meta()['casts'];

        return is_array($casts) && ($casts[$key] ?? null) === $type;
    }

    public function exists(): bool
    {
        return $this->exists;
    }

    public function getKey(): mixed
    {
        $value = $this->attributes[$this->getKeyName()] ?? null;

        if ($value === null) {
            return null;
        }

        if ($this->getKeyType() === 'int') {
            return (int) $value;
        }

        return $value;
    }

    // ---------------------------------------------------------------------
    // Attributes
    // ---------------------------------------------------------------------

    /**
     * @param array<string, mixed> $attributes
     */
    public function fill(array $attributes): static
    {
        foreach ($attributes as $key => $value) {
            if (!$this->isFillable($key)) {
                throw new MassAssignmentException(
                    'Add [' . static::class . "::{$key}] to the \$fillable property to allow mass assignment.",
                );
            }

            $this->setAttribute($key, $value);
        }

        return $this;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function forceFill(array $attributes): static
    {
        foreach ($attributes as $key => $value) {
            $this->setAttribute($key, $value);
        }

        return $this;
    }

    public function isFillable(string $key): bool
    {
        $fillable = $this->meta()['fillable'];

        if (!is_array($fillable)) {
            return false;
        }

        if (in_array('*', $fillable, true)) {
            return true;
        }

        return in_array($key, $fillable, true);
    }

    public function setAttribute(string $key, mixed $value): void
    {
        $casts = $this->meta()['casts'];
        $cast = is_array($casts) ? ($casts[$key] ?? null) : null;

        if (is_string($cast)) {
            $value = $this->prepareForStorage($cast, $value);
        }

        $this->attributes[$key] = $value;
    }

    protected function prepareForStorage(string $cast, mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        return match (true) {
            $cast === 'array' || $cast === 'json' => is_array($value) || is_object($value) ? json_encode($value, JSON_THROW_ON_ERROR) : $value,
            $cast === 'object' => is_array($value) || is_object($value) ? json_encode($value, JSON_THROW_ON_ERROR) : $value,
            $cast === 'date' && $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            ($cast === 'datetime' || $cast === 'immutable_datetime') && $value instanceof DateTimeInterface => $value->format('Y-m-d H:i:s'),
            $cast === 'boolean' || $cast === 'bool' => (bool) $value,
            default => $value,
        };
    }

    public function getAttribute(string $key): mixed
    {
        if (array_key_exists($key, $this->attributes)) {
            return $this->castAttribute($key, $this->attributes[$key]);
        }

        if (array_key_exists($key, $this->relations)) {
            return $this->relations[$key];
        }

        if (RelationMethod::exists($this, $key)) {
            $relation = $this->{$key}();

            if ($relation instanceof Relation) {
                return $this->loadRelationValue($key, $relation);
            }
        }

        return null;
    }

    protected function castAttribute(string $key, mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        $casts = $this->meta()['casts'];
        $cast = is_array($casts) ? ($casts[$key] ?? null) : null;

        if (!is_string($cast)) {
            return $value;
        }

        return match ($cast) {
            'int', 'integer' => (int) $value,
            'float', 'double' => (float) $value,
            'decimal' => (string) $value,
            'bool', 'boolean' => (bool) $value,
            'string' => (string) $value,
            'array', 'json' => $this->decodeJson($value, true),
            'object' => $this->decodeJson($value, false),
            'date' => new Date((string) $value),
            'datetime', 'immutable_datetime' => new Date((string) $value),
            default => $value,
        };
    }

    protected function decodeJson(mixed $value, bool $associative): mixed
    {
        if (!is_string($value)) {
            return $value;
        }

        $decoded = json_decode($value, $associative);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : $value;
    }

    /**
     * @return array<string, mixed>
     */
    public function getAttributes(): array
    {
        return $this->attributes;
    }

    /**
     * @return array<string, mixed>
     */
    public function getOriginal(): array
    {
        return $this->original;
    }

    /**
     * @return array<string, mixed>
     */
    public function getDirty(): array
    {
        $dirty = [];

        foreach ($this->attributes as $key => $value) {
            if (!array_key_exists($key, $this->original) || !$this->valuesEqual($this->original[$key], $value)) {
                $dirty[$key] = $value;
            }
        }

        return $dirty;
    }

    public function isDirty(?string $key = null): bool
    {
        $dirty = $this->getDirty();

        if ($key === null) {
            return $dirty !== [];
        }

        return array_key_exists($key, $dirty);
    }

    public function syncOriginal(): static
    {
        $this->original = $this->attributes;

        return $this;
    }

    protected function valuesEqual(mixed $a, mixed $b): bool
    {
        if ($a === null || $b === null) {
            return $a === $b;
        }

        if (is_bool($a) || is_bool($b)) {
            return (bool) $a === (bool) $b;
        }

        if ((is_int($a) || is_float($a) || is_string($a)) && (is_int($b) || is_float($b) || is_string($b))) {
            return (string) $a === (string) $b;
        }

        return $a == $b;
    }

    // ---------------------------------------------------------------------
    // Relations
    // ---------------------------------------------------------------------

    /**
     * @param class-string<Model> $related
     */
    protected function hasOne(string $related, ?string $foreignKey = null, ?string $localKey = null): HasOne
    {
        return new HasOne($this, $related, $foreignKey, $localKey);
    }

    /**
     * @param class-string<Model> $related
     */
    protected function hasMany(string $related, ?string $foreignKey = null, ?string $localKey = null): HasMany
    {
        return new HasMany($this, $related, $foreignKey, $localKey);
    }

    /**
     * @param class-string<Model> $related
     */
    protected function belongsTo(string $related, ?string $foreignKey = null, ?string $ownerKey = null): BelongsTo
    {
        return new BelongsTo($this, $related, $foreignKey, $ownerKey);
    }

    /**
     * @param class-string<Model> $related
     */
    protected function belongsToMany(string $related, ?string $table = null, ?string $foreignPivotKey = null, ?string $relatedPivotKey = null): BelongsToMany
    {
        return new BelongsToMany($this, $related, $table, $foreignPivotKey, $relatedPivotKey);
    }

    /**
     * Short names for the *_type column: Model::morphMap(['car' => Car::class]).
     *
     * @param array<string, class-string<Model>> $map
     */
    public static function morphMap(array $map): void
    {
        self::$morphMap = $map + self::$morphMap;
    }

    /**
     * @return class-string<Model>|null null for a name that is no model
     */
    public static function morphedModel(string $type): ?string
    {
        $class = self::$morphMap[$type] ?? $type;

        return is_subclass_of($class, self::class) ? $class : null;
    }

    public function getMorphClass(): string
    {
        $alias = array_search(static::class, self::$morphMap, true);

        return $alias === false ? static::class : (string) $alias;
    }

    /**
     * Many records of several kinds of owner, told apart by {name}_type.
     *
     * @param class-string<Model> $related
     */
    protected function morphMany(string $related, string $name): Relations\MorphMany
    {
        return new Relations\MorphMany($this, $related, $name);
    }

    /**
     * @param class-string<Model> $related
     */
    protected function morphOne(string $related, string $name): Relations\MorphOne
    {
        return new Relations\MorphOne($this, $related, $name);
    }

    /**
     * The owner named by {name}_type and {name}_id.
     */
    protected function morphTo(string $name): Relations\MorphTo
    {
        return new Relations\MorphTo($this, $name);
    }

    /**
     * Records reached through another model: a branch has many sales through
     * its cars.
     *
     * @param class-string<Model> $related
     * @param class-string<Model> $through
     * @param string|null         $firstKey  on $through, pointing here
     * @param string|null         $secondKey on $related, pointing to $through
     */
    protected function hasManyThrough(string $related, string $through, ?string $firstKey = null, ?string $secondKey = null): Relations\HasManyThrough
    {
        return new Relations\HasManyThrough($this, $related, $through, $firstKey, $secondKey);
    }

    /**
     * @param class-string<Model> $related
     * @param class-string<Model> $through
     */
    protected function hasOneThrough(string $related, string $through, ?string $firstKey = null, ?string $secondKey = null): Relations\HasOneThrough
    {
        return new Relations\HasOneThrough($this, $related, $through, $firstKey, $secondKey);
    }

    protected function loadRelationValue(string $key, Relation $relation): mixed
    {
        $context = $this->relationContext;

        if ($context !== null) {
            // Load the relation for the whole collection in one query.
            if (!isset($context->loaded[$key])) {
                $context->loaded[$key] = true;
                $relation->eagerLoad($context->models, $key);
            }

            return $this->relations[$key] ?? null;
        }

        if (static::$preventLazyLoading && !isset($this->eagerLoaded[$key])) {
            throw new LazyLoadingViolationException(
                "Attempted to lazy load [{$key}] on model [" . static::class . ']. Use with() to eager load the relation.',
            );
        }

        $this->relations[$key] = $relation->getResults();
        $this->eagerLoaded[$key] = true;

        return $this->relations[$key];
    }

    public function setRelation(string $name, mixed $value): static
    {
        $this->relations[$name] = $value;

        return $this;
    }

    public function getRelation(string $name): mixed
    {
        return $this->relations[$name] ?? null;
    }

    public function relationLoaded(string $name): bool
    {
        return array_key_exists($name, $this->relations);
    }

    /**
     * @return array<string, mixed>
     */
    public function getRelations(): array
    {
        return $this->relations;
    }

    public function markEagerLoaded(string $name): void
    {
        $this->eagerLoaded[$name] = true;
    }

    public function setRelationContext(?RelationContext $context): void
    {
        $this->relationContext = $context;
    }

    // ---------------------------------------------------------------------
    // Persistence
    // ---------------------------------------------------------------------

    public function save(): bool
    {
        if (!$this->fire('saving')) {
            return false;
        }

        if ($this->exists) {
            $changed = $this->getDirty() !== [];

            if ($changed && !$this->fire('updating')) {
                return false;
            }

            $this->performUpdate();

            if ($changed) {
                $this->fire('updated');
            }
        } else {
            if (!$this->fire('creating')) {
                return false;
            }

            $this->performInsert();
            $this->fire('created');
        }

        $this->fire('saved');

        return true;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function update(array $attributes = []): bool
    {
        if ($attributes !== []) {
            $this->fill($attributes);
        }

        return $this->save();
    }

    protected function performInsert(): bool
    {
        if ($this->usesTimestamps()) {
            $now = $this->freshTimestampString();
            $createdAt = $this->getCreatedAtColumn();
            $updatedAt = $this->getUpdatedAtColumn();

            if (!array_key_exists($createdAt, $this->attributes)) {
                $this->attributes[$createdAt] = $now;
            }

            if (!array_key_exists($updatedAt, $this->attributes)) {
                $this->attributes[$updatedAt] = $now;
            }
        }

        $attributes = $this->attributes;
        $keyName = $this->getKeyName();

        if ($this->getIncrementing() && !array_key_exists($keyName, $attributes)) {
            $id = $this->newQuery()->insertGetId($attributes, $keyName);
            $this->attributes[$keyName] = $id;
        } else {
            $this->newQuery()->insert($attributes);
        }

        $this->exists = true;
        $this->wasRecentlyCreated = true;
        $this->syncOriginal();

        return true;
    }

    /**
     * The key of the row this model was loaded from, whatever the attribute
     * says now.
     */
    private function savedKey(): mixed
    {
        return $this->original[$this->getKeyName()] ?? $this->getKey();
    }

    protected function performUpdate(): bool
    {
        $keyName = $this->getKeyName();

        // The database hands out an incrementing key; a save never changes it.
        if ($this->getIncrementing() && isset($this->original[$keyName])) {
            $this->attributes[$keyName] = $this->original[$keyName];
        }

        $dirty = $this->getDirty();

        if ($this->usesTimestamps() && $dirty !== []) {
            $updatedAt = $this->getUpdatedAtColumn();

            if (!array_key_exists($updatedAt, $dirty)) {
                $this->attributes[$updatedAt] = $this->freshTimestampString();
                $dirty = $this->getDirty();
            }
        }

        if ($dirty === []) {
            return true;
        }

        $query = $this->newQuery();

        if ($this->usesSoftDeletes()) {
            $query->withTrashed();
        }

        $query->where($this->getKeyName(), '=', $this->savedKey())->update($dirty);
        $this->changes = $dirty;
        $this->syncOriginal();

        return true;
    }

    public function delete(): bool
    {
        if (!$this->exists) {
            return true;
        }

        if (!$this->usesSoftDeletes()) {
            return $this->forceDelete();
        }

        if (!$this->fire('deleting')) {
            return false;
        }

        $this->setAttribute($this->getDeletedAtColumn(), $this->freshTimestampString());
        $this->performUpdate();
        $this->fire('deleted');

        return true;
    }

    public function forceDelete(): bool
    {
        if (!$this->exists) {
            return true;
        }

        if (!$this->fire('deleting')) {
            return false;
        }

        $query = $this->newQuery();

        if ($this->usesSoftDeletes()) {
            $query->withTrashed();
        }

        $deleted = $query->where($this->getKeyName(), '=', $this->savedKey())->forceDelete();
        $this->exists = false;
        $this->fire('deleted');

        return $deleted > 0;
    }

    public function wasRecentlyCreated(): bool
    {
        return $this->wasRecentlyCreated;
    }

    /**
     * Add to a column of this record, safely while others do the same.
     *
     * @param array<string, mixed> $extra other columns to set
     */
    public function increment(string $column, int|float $amount = 1, array $extra = []): bool
    {
        if (!$this->exists) {
            return false;
        }

        if ($this->usesTimestamps()) {
            $extra += [$this->getUpdatedAtColumn() => $this->freshTimestampString()];
        }

        $query = $this->newQuery();

        if ($this->usesSoftDeletes()) {
            $query->withTrashed();
        }

        $changed = $query->where($this->getKeyName(), '=', $this->savedKey())->getQuery()->increment($column, $amount, $extra);

        $this->attributes[$column] = ($this->attributes[$column] ?? 0) + $amount;
        $this->attributes = $extra + $this->attributes;
        $this->changes = [$column => $this->attributes[$column]] + $extra;

        foreach (array_keys($this->changes) as $name) {
            $this->original[$name] = $this->attributes[$name];
        }

        return $changed > 0;
    }

    /**
     * @param array<string, mixed> $extra
     */
    public function decrement(string $column, int|float $amount = 1, array $extra = []): bool
    {
        return $this->increment($column, -$amount, $extra);
    }

    /**
     * Set updated_at to now.
     */
    public function touch(): bool
    {
        if (!$this->usesTimestamps()) {
            return false;
        }

        $this->attributes[$this->getUpdatedAtColumn()] = $this->freshTimestampString();

        return $this->save();
    }

    /**
     * An unsaved copy, without key and timestamps.
     *
     * @param list<string> $except
     */
    public function replicate(array $except = []): static
    {
        $skip = [$this->getKeyName(), $this->getCreatedAtColumn(), $this->getUpdatedAtColumn(), ...$except];

        if ($this->usesSoftDeletes()) {
            $skip[] = $this->getDeletedAtColumn();
        }

        $copy = new static();
        $copy->attributes = array_diff_key($this->attributes, array_flip($skip));

        return $copy;
    }

    /**
     * What the last save changed.
     *
     * @return array<string, mixed>
     */
    public function getChanges(): array
    {
        return $this->changes;
    }

    public function wasChanged(?string $key = null): bool
    {
        return $key === null ? $this->changes !== [] : array_key_exists($key, $this->changes);
    }

    public function load(string ...$relations): static
    {
        if ($relations !== []) {
            $this->newQuery()->loadRelations([$this], array_values($relations));
        }

        return $this;
    }

    public function loadMissing(string ...$relations): static
    {
        return $this->load(...array_values(array_filter(
            $relations,
            fn (string $relation): bool => !$this->relationLoaded(explode('.', $relation)[0]),
        )));
    }

    public function refresh(): static
    {
        $query = $this->newQuery();

        if ($this->usesSoftDeletes()) {
            $query->withTrashed();
        }

        $fresh = $query->where($this->getKeyName(), '=', $this->savedKey())->first();

        if ($fresh instanceof static) {
            $this->attributes = $fresh->attributes;
            $this->original = $fresh->original;
            $this->relations = $fresh->relations;
            $this->exists = true;
        }

        return $this;
    }

    public function fresh(): ?static
    {
        $model = $this->newQuery()->where($this->getKeyName(), '=', $this->savedKey())->first();

        return $model instanceof static ? $model : null;
    }

    protected function freshTimestampString(): string
    {
        return date('Y-m-d H:i:s');
    }

    // ---------------------------------------------------------------------
    // Serialization
    // ---------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $result = [];
        $hidden = $this->meta()['hidden'];

        foreach ($this->attributes as $key => $value) {
            if (is_array($hidden) && in_array($key, $hidden, true)) {
                continue;
            }

            $result[$key] = $this->serializeValue($this->getAttribute($key));
        }

        foreach ($this->relations as $name => $relation) {
            $result[$name] = $this->serializeValue($relation);
        }

        return $result;
    }

    protected function serializeValue(mixed $value): mixed
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d\TH:i:sP');
        }

        if ($value instanceof Model) {
            return $value->toArray();
        }

        if ($value instanceof ModelCollection) {
            return $value->toArray();
        }

        if (is_array($value)) {
            return array_map(fn (mixed $item): mixed => $this->serializeValue($item), $value);
        }

        if ($value instanceof JsonSerializable) {
            return $value->jsonSerialize();
        }

        return $value;
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    // ---------------------------------------------------------------------
    // Magic accessors
    // ---------------------------------------------------------------------

    public function __get(string $key): mixed
    {
        return $this->getAttribute($key);
    }

    public function __set(string $key, mixed $value): void
    {
        $this->setAttribute($key, $value);
    }

    public function __isset(string $key): bool
    {
        return $this->getAttribute($key) !== null;
    }

    public function __unset(string $key): void
    {
        unset($this->attributes[$key], $this->relations[$key]);
    }

    public function offsetExists(mixed $offset): bool
    {
        return is_string($offset) && $this->getAttribute($offset) !== null;
    }

    public function offsetGet(mixed $offset): mixed
    {
        return is_string($offset) ? $this->getAttribute($offset) : null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        if (is_string($offset)) {
            $this->setAttribute($offset, $value);
        }
    }

    public function offsetUnset(mixed $offset): void
    {
        if (is_string($offset)) {
            unset($this->attributes[$offset], $this->relations[$offset]);
        }
    }
}
