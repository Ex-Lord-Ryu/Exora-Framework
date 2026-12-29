<?php

declare(strict_types=1);

namespace Exora\Tests\Database;

use Exora\Database\DatabaseManager;
use Exora\Database\Orm\Choices;
use Exora\Database\Orm\Model;
use Exora\Database\Schema\Blueprint;
use PHPUnit\Framework\TestCase;

class ChoicesTest extends TestCase
{
    public function test_a_few_entries_found_by_name_with_the_chosen_one(): void
    {
        $db = new DatabaseManager(['default' => 'main', 'connections' => ['main' => ['driver' => 'sqlite', 'database' => ':memory:']]]);
        Model::setConnectionResolver($db);
        $db->connection()->getSchemaBuilder()->create('choice_parts', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('secret')->nullable();
        });

        foreach (range(1, 60) as $number) {
            $db->connection()->table('choice_parts')->insert(['name' => sprintf('Part %02d', $number), 'secret' => 'x']);
        }

        $first = Choices::for(ChoicePart::class);
        $this->assertCount(50, $first);
        $this->assertSame(['value' => '1', 'label' => 'Part 01'], $first[0]);
        $this->assertSame(['value' => '60', 'label' => 'Part 60'], Choices::for(ChoicePart::class, selected: 60)[0]);
        $this->assertSame([['value' => '42', 'label' => 'Part 42']], Choices::for(ChoicePart::class, 'rt 42'));
        $this->assertSame([], Choices::for(ChoicePart::class, '%'));
    }
}

class ChoicePart extends Model
{
    protected string $table = 'choice_parts';

    protected bool $timestamps = false;
}
