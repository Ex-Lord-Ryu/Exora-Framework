<?php

declare(strict_types=1);

namespace Exora\Database;

use Exora\Database\Orm\Model;

/**
 * Makes models filled with sample values, for tests and seeders:
 *
 *   PostFactory::new()->create(['title' => 'Hello']);
 *   PostFactory::new()->createMany(20);
 *
 * @template TModel of Model
 */
abstract class Factory
{
    private const WORDS = [
        'amber', 'bright', 'cedar', 'delta', 'ember', 'forest', 'garden', 'harbor', 'island', 'juniper',
        'kettle', 'lantern', 'meadow', 'north', 'orchard', 'pebble', 'quiet', 'river', 'silver', 'timber',
    ];

    /** @var class-string<TModel> */
    protected string $model;

    /** @var array<string, mixed> */
    private array $state = [];

    /**
     * The values of one model.
     *
     * @return array<string, mixed>
     */
    abstract public function definition(): array;

    final public function __construct()
    {
    }

    /**
     * @return static
     */
    public static function new(): static
    {
        // @phpstan-ignore return.type (the subclass fixes TModel)
        return new static();
    }

    /**
     * The same factory with some values fixed.
     *
     * @param array<string, mixed> $attributes
     */
    public function state(array $attributes): static
    {
        $factory = clone $this;
        $factory->state = $attributes + $factory->state;

        return $factory;
    }

    /**
     * A model that is not saved.
     *
     * @param array<string, mixed> $attributes
     *
     * @return TModel
     */
    public function make(array $attributes = []): Model
    {
        $model = new $this->model();
        // Not only the fillable fields: a factory is the project's own code.
        $model->forceFill($attributes + $this->state + $this->definition());

        return $model;
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return TModel
     */
    public function create(array $attributes = []): Model
    {
        $model = $this->make($attributes);
        $model->save();

        return $model;
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return list<TModel>
     */
    public function createMany(int $count, array $attributes = []): array
    {
        $models = [];

        for ($i = 0; $i < $count; $i++) {
            $models[] = $this->create($attributes);
        }

        return $models;
    }

    protected function word(): string
    {
        return self::WORDS[array_rand(self::WORDS)];
    }

    protected function sentence(int $words = 6): string
    {
        $sentence = [];

        for ($i = 0; $i < max(1, $words); $i++) {
            $sentence[] = $this->word();
        }

        return ucfirst(implode(' ', $sentence)) . '.';
    }

    protected function name(): string
    {
        return ucfirst($this->word()) . ' ' . ucfirst($this->word());
    }

    /**
     * Different every time, on a domain that receives no mail.
     */
    protected function email(): string
    {
        return $this->word() . '.' . bin2hex(random_bytes(5)) . '@example.test';
    }

    protected function number(int $min = 0, int $max = 1000): int
    {
        return random_int($min, $max);
    }

    /**
     * @param non-empty-array<mixed> $values
     */
    protected function pick(array $values): mixed
    {
        return $values[array_rand($values)];
    }
}
