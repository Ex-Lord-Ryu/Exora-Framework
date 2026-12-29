<?php

declare(strict_types=1);

namespace Exora\Database\Orm;

/**
 * The entries of a <select> that points to another table: a few at a time, found
 * by name, so a table with thousands of rows stays usable.
 *
 * Only the key and the label leave the database.
 */
class Choices
{
    /** The first of these a table has is shown to people. */
    private const LABELS = ['name', 'title', 'label', 'code'];

    /**
     * @param class-string<Model> $model
     * @param mixed               $selected key that must be in the list
     *
     * @return list<array{value: string, label: string}>
     */
    public static function for(string $model, ?string $search = null, mixed $selected = null, int $limit = 50): array
    {
        $instance = new $model();
        $key = $instance->getKeyName();
        $columns = $instance->getConnection()->getSchemaBuilder()->getColumnListing($instance->getTable());
        $label = array_values(array_intersect(self::LABELS, $columns))[0] ?? $key;
        $query = $model::query()->orderBy($label);
        $search = trim((string) $search);

        if ($search !== '') {
            if ($label !== $key) {
                $query->getQuery()->whereContains($label, $search);
            } else {
                $query->where($key, '=', ctype_digit($search) ? (int) $search : 0);
            }
        }

        $found = $query->limit(max(1, $limit))->get()->models();

        if ($search === '' && is_scalar($selected) && (string) $selected !== ''
            && !array_filter($found, static fn (Model $row): bool => (string) $row->getKey() === (string) $selected)) {
            $current = $model::query()->where($key, '=', $selected)->first();

            if ($current !== null) {
                array_unshift($found, $current);
            }
        }

        return array_map(static fn (Model $row): array => [
            'value' => (string) $row->getKey(),
            'label' => (string) ($row->getAttribute($label) ?? $row->getKey()),
        ], $found);
    }
}
