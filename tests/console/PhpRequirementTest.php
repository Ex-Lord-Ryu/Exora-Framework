<?php

declare(strict_types=1);

namespace Exora\Tests\Console;

use PHPUnit\Framework\TestCase;

class PhpRequirementTest extends TestCase
{
    public function test_every_package_requires_php_83(): void
    {
        $root = dirname(__DIR__, 2);
        $files = [$root . '/composer.json', $root . '/skeleton/composer.json', ...(glob($root . '/packages/*/composer.json') ?: [])];

        foreach ($files as $file) {
            $data = json_decode((string) file_get_contents($file), true);
            $this->assertIsArray($data);
            $this->assertSame('^8.3', $data['require']['php'] ?? null, $file);
        }
    }
}
