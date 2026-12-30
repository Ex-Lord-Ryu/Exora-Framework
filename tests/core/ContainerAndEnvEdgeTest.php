<?php

declare(strict_types=1);

namespace Exora\Tests\Core;

use Exora\Core\Container\Container;
use Exora\Core\Env\Dotenv;
use PHPUnit\Framework\TestCase;

/** C-01 and C-02 of the 1.11.0 audit. */
class ContainerAndEnvEdgeTest extends TestCase
{
    public function testAQuotedEnvValueStaysText(): void
    {
        $values = Dotenv::parse("A=\"true\"\nB='null'\nC=true\nD=null\nE=\"empty\"");

        self::assertSame(['A' => 'true', 'B' => 'null', 'C' => true, 'D' => null, 'E' => 'empty'], $values);
    }

    public function testADependencyThatFailsIsReportedNotReplacedByNull(): void
    {
        $this->expectExceptionMessage('database is down');

        (new Container())->make(NeedsBroken::class);
    }

    public function testADependencyNothingProvidesKeepsItsDefault(): void
    {
        self::assertNull((new Container())->make(NeedsUnbound::class)->dependency);
    }
}

class Broken
{
    public function __construct()
    {
        throw new \RuntimeException('database is down');
    }
}

class NeedsBroken
{
    public function __construct(public ?Broken $dependency = null)
    {
    }
}

interface Unbound
{
}

class NeedsUnbound
{
    public function __construct(public ?Unbound $dependency = null)
    {
    }
}
