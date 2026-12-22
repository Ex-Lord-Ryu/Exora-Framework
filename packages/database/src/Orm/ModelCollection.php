<?php

declare(strict_types=1);

namespace Exora\Database\Orm;

use Exora\Core\Support\Collection;
use JsonSerializable;

/**
 * Collection of Model instances returned by Model queries.
 */
class ModelCollection extends Collection implements JsonSerializable
{
    /**
     * @param list<mixed> $items
     */
    public function __construct(array $items = [])
    {
        parent::__construct(array_values($items));

        $context = new RelationContext();

        foreach ($this->items as $item) {
            if ($item instanceof Model) {
                $context->models[] = $item;
                $item->setRelationContext($context);
            }
        }
    }

    /**
     * Eager load relations for every model in this collection.
     */
    public function load(string ...$relations): static
    {
        $models = $this->models();

        if ($models !== [] && $relations !== []) {
            (new ModelQuery($models[0]))->loadRelations($models, array_values($relations));
        }

        return $this;
    }

    /**
     * @return list<Model>
     */
    public function models(): array
    {
        $models = [];

        foreach ($this->items as $item) {
            if ($item instanceof Model) {
                $models[] = $item;
            }
        }

        return $models;
    }

    /**
     * @return array<int|string, mixed>
     */
    public function pluck(string $value, ?string $key = null): array
    {
        $result = [];

        foreach ($this->items as $item) {
            if (!$item instanceof Model) {
                continue;
            }

            if ($key === null) {
                $result[] = $item->getAttribute($value);
            } else {
                $result[(string) $item->getAttribute($key)] = $item->getAttribute($value);
            }
        }

        return $result;
    }

    /**
     * @return array<int|string, mixed>
     */
    public function toArray(): array
    {
        return array_map(static fn (mixed $item): mixed => $item instanceof Model ? $item->toArray() : $item, $this->items);
    }

    /**
     * @return array<int|string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
