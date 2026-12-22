<?php

declare(strict_types=1);

namespace Exora\Database;

abstract class Seeder
{
    /**
     * @param class-string<Seeder>|list<class-string<Seeder>> $seeders
     */
    public function call(string|array $seeders): void
    {
        foreach (is_array($seeders) ? $seeders : [$seeders] as $seeder) {
            if (!class_exists($seeder)) {
                throw new DatabaseException("Seeder class [{$seeder}] does not exist.");
            }

            $instance = new $seeder();

            if (!$instance instanceof self) {
                throw new DatabaseException("Seeder [{$seeder}] must extend " . self::class . '.');
            }

            $instance->run();
        }
    }

    abstract public function run(): void;
}
