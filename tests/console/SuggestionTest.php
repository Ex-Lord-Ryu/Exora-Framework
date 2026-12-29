<?php

declare(strict_types=1);

namespace Exora\Tests\Console;

use Exora\Console\Application;
use Exora\Console\Commands\MigrateCommand;
use Exora\Console\Commands\MigrateFreshCommand;
use Exora\Console\Output;
use PHPUnit\Framework\TestCase;

class SuggestionTest extends TestCase
{
    public function test_a_mistyped_command_names_the_near_one(): void
    {
        $console = new Application();
        $console->add(new MigrateCommand());
        $console->add(new MigrateFreshCommand());
        $stream = fopen('php://memory', 'r+b');
        $this->assertNotFalse($stream);

        $this->assertSame(1, $console->run(['exora', 'migrat'], new Output($stream)));
        rewind($stream);

        $this->assertStringContainsString('Did you mean: migrate?', (string) stream_get_contents($stream));
    }
}
