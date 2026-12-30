<?php

declare(strict_types=1);

namespace Exora\Database\Orm\Relations;

use Exora\Core\Support\Str;
use Exora\Database\Connection;
use Exora\Database\Orm\Model;
use Exora\Database\Orm\ModelCollection;
use Exora\Database\Orm\ModelQuery;
use Exora\Database\Query\Builder;
use InvalidArgumentException;

class BelongsToMany extends Relation
{
    protected string $table;

    protected string $foreignPivotKey;

    protected string $relatedPivotKey;

    protected string $parentKey;

    protected string $relatedKey;

    /**
     * @param class-string<Model> $related
     */
    public function __construct(
        Model $parent,
        string $related,
        ?string $table = null,
        ?string $foreignPivotKey = null,
        ?string $relatedPivotKey = null,
    ) {
        parent::__construct($parent, $related);

        $relatedInstance = $this->getRelated();
        $this->parentKey = $parent->getKeyName();
        $this->relatedKey = $relatedInstance->getKeyName();

        $parentSegment = Str::snake($this->basename($parent::class));
        $relatedSegment = Str::snake($this->basename($related));

        $segments = [$parentSegment, $relatedSegment];
        sort($segments);

        $this->table = $table ?? implode('_', $segments);
        $this->foreignPivotKey = $foreignPivotKey ?? $parentSegment . '_' . $this->parentKey;
        $this->relatedPivotKey = $relatedPivotKey ?? $relatedSegment . '_' . $this->relatedKey;
    }

    public function getTable(): string
    {
        return $this->table;
    }

    public function getForeignPivotKeyName(): string
    {
        return $this->foreignPivotKey;
    }

    public function getRelatedPivotKeyName(): string
    {
        return $this->relatedPivotKey;
    }

    protected function baseQuery(): ModelQuery
    {
        $related = $this->getRelated();
        $relatedTable = $related->getTable();

        return $related->newQuery()
            ->select([
                $relatedTable . '.*',
                $this->table . '.' . $this->foreignPivotKey . ' as __pivot_foreign',
                $this->table . '.' . $this->relatedPivotKey . ' as __pivot_related',
            ])
            ->join(
                $this->table,
                $this->table . '.' . $this->relatedPivotKey,
                '=',
                $relatedTable . '.' . $this->relatedKey,
            );
    }

    /**
     * @param array<string, mixed> $row
     */
    protected function newPivotModel(array $row): Model
    {
        $pivot = [];

        foreach (['__pivot_foreign' => $this->foreignPivotKey, '__pivot_related' => $this->relatedPivotKey] as $alias => $column) {
            if (array_key_exists($alias, $row)) {
                $pivot[$column] = $row[$alias];
                unset($row[$alias]);
            }
        }

        $model = $this->getRelated()->newFromRow($row);
        $model->setRelation('pivot', $pivot);

        return $model;
    }

    public function getResults(): ModelCollection
    {
        $value = $this->parent->getAttribute($this->parentKey);

        if ($value === null) {
            return new ModelCollection([]);
        }

        $rows = $this->baseQuery()
            ->where($this->table . '.' . $this->foreignPivotKey, '=', $value)
            ->getRows();

        $models = [];

        foreach ($rows as $row) {
            $models[] = $this->newPivotModel($row);
        }

        return new ModelCollection($models);
    }

    public function constrainExistence(Builder $query, string $parent, string $related): void
    {
        $query->join($this->table, $this->table . '.' . $this->relatedPivotKey, '=', $related . '.' . $this->relatedKey)
            ->whereColumn($this->table . '.' . $this->foreignPivotKey, '=', $parent . '.' . $this->parentKey);
    }

    public function eagerLoad(array $models, string $relationName): void
    {
        $values = [];

        foreach ($models as $model) {
            $value = $model->getAttribute($this->parentKey);

            if ($value !== null) {
                $values[(string) $value] = $value;
            }
        }

        /** @var array<string, list<Model>> $dictionary */
        $dictionary = [];

        foreach ($this->batches($values) as $batch) {
            $rows = $this->baseQuery()
                ->whereIn($this->table . '.' . $this->foreignPivotKey, $batch)
                ->getRows();

            foreach ($rows as $row) {
                $foreign = $row['__pivot_foreign'] ?? null;

                if ($foreign !== null) {
                    $dictionary[(string) $foreign][] = $this->newPivotModel($row);
                }
            }
        }

        foreach ($models as $model) {
            $key = $model->getAttribute($this->parentKey);
            $group = $key !== null ? ($dictionary[(string) $key] ?? []) : [];

            $model->setRelation($relationName, new ModelCollection($group));
            $model->markEagerLoaded($relationName);
        }
    }

    // ---------------------------------------------------------------------
    // Pivot writes
    // ---------------------------------------------------------------------

    /**
     * Attach related ids to the parent. Accepts an id, a list of ids, or a map
     * of id => extra pivot attributes.
     *
     * @param int|string|array<int|string, mixed> $ids
     * @param array<string, mixed> $attributes
     */
    public function attach(array|int|string $ids, array $attributes = []): int
    {
        $parentValue = $this->parent->getAttribute($this->parentKey);

        if ($parentValue === null) {
            throw new \RuntimeException('Cannot attach related models: parent key is null.');
        }

        $rows = [];
        $isList = !is_array($ids) || array_is_list($ids);

        foreach (is_array($ids) ? $ids : [$ids] as $key => $value) {
            $id = $isList ? $value : $key;
            $extra = !$isList && is_array($value) ? $value : [];

            $rows[] = array_merge([
                $this->foreignPivotKey => $parentValue,
                $this->relatedPivotKey => $id,
            ], $attributes, $extra);
        }

        if ($rows === []) {
            return 0;
        }

        // One insert per row: each may carry its own pivot columns.
        $this->parent->getConnection()->transaction(function (Connection $db) use ($rows): void {
            foreach ($rows as $row) {
                $db->table($this->table)->insert($row);
            }
        });

        return count($rows);
    }

    /**
     * @param int|string|list<int|string>|null $ids
     */
    public function detach(array|int|string|null $ids = null): int
    {
        $parentValue = $this->parent->getAttribute($this->parentKey);

        if ($parentValue === null) {
            return 0;
        }

        $query = $this->parent->getConnection()->table($this->table)
            ->where($this->foreignPivotKey, '=', $parentValue);

        if ($ids !== null) {
            $query->whereIn($this->relatedPivotKey, $this->normalizeIds($ids));
        }

        return $query->delete();
    }

    /**
     * @param array<int|string, mixed> $ids
     * @return array{attached: list<string>, detached: list<string>, updated: list<string>}
     */
    public function sync(array $ids): array
    {
        return $this->parent->getConnection()->transaction(fn (): array => $this->applySync($ids));
    }

    /**
     * @param array<int|string, mixed> $ids
     * @return array{attached: list<string>, detached: list<string>, updated: list<string>}
     */
    private function applySync(array $ids): array
    {
        /** @var array<string, array<string, mixed>> $target */
        $target = [];
        $isList = array_is_list($ids);

        foreach ($ids as $key => $value) {
            if ($isList) {
                $target[(string) $value] = [];
            } else {
                $target[(string) $key] = is_array($value) ? $value : [];
            }
        }

        /** @var array<string, bool> $current */
        $current = [];

        foreach ($this->getResults()->pluck($this->relatedKey) as $id) {
            $current[(string) $id] = true;
        }

        $attached = [];
        $detached = [];
        $detachIds = [];

        foreach ($target as $id => $attributes) {
            if (!isset($current[(string) $id])) {
                $this->attach([(string) $id => $attributes]);
                $attached[] = (string) $id;
            }
        }

        foreach ($current as $id => $_) {
            if (!isset($target[(string) $id])) {
                $detached[] = (string) $id;
                $detachIds[] = (string) $id;
            }
        }

        if ($detachIds !== []) {
            $this->detach($detachIds);
        }

        return ['attached' => $attached, 'detached' => $detached, 'updated' => []];
    }

    /**
     * @param int|string|list<int|string> $ids
     * @return list<int|string>
     */
    protected function normalizeIds(array|int|string $ids): array
    {
        if (!is_array($ids)) {
            return [$ids];
        }

        $result = [];

        foreach ($ids as $key => $value) {
            $result[] = array_is_list($ids) ? $value : $key;
        }

        if ($result === [] && $ids !== []) {
            throw new InvalidArgumentException('Invalid pivot ids.');
        }

        return $result;
    }
}
