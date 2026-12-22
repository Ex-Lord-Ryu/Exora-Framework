<?php

declare(strict_types=1);

namespace Exora\Tests\Core;

use Exora\Core\Container\BindingResolutionException;
use Exora\Core\Container\CircularDependencyException;
use Exora\Core\Container\Container;
use Exora\Core\Container\EntryNotFoundException;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

interface SampleInterface
{
}

class SampleService implements SampleInterface
{
    public static int $instances = 0;

    public function __construct()
    {
        self::$instances++;
    }
}

class DependentService
{
    public function __construct(public SampleInterface $service)
    {
    }
}

class DefaultValueService
{
    public function __construct(public string $name = 'exora')
    {
    }
}

class OptionalDependency
{
    public function __construct(public ?SampleInterface $service = null)
    {
    }
}

class CyclicA
{
    public function __construct(public CyclicB $b)
    {
    }
}

class CyclicB
{
    public function __construct(public CyclicA $a)
    {
    }
}

abstract class AbstractService
{
}

class ContainerTest extends TestCase
{
    protected function setUp(): void
    {
        SampleService::$instances = 0;
    }

    public function test_bind_resolves_new_instance_each_time(): void
    {
        $container = new Container();
        $container->bind(SampleInterface::class, SampleService::class);

        $a = $container->make(SampleInterface::class);
        $b = $container->make(SampleInterface::class);

        $this->assertInstanceOf(SampleService::class, $a);
        $this->assertNotSame($a, $b);
        $this->assertSame(2, SampleService::$instances);
    }

    public function test_singleton_returns_same_instance(): void
    {
        $container = new Container();
        $container->singleton(SampleInterface::class, SampleService::class);

        $this->assertSame($container->make(SampleInterface::class), $container->make(SampleInterface::class));
        $this->assertSame(1, SampleService::$instances);
    }

    public function test_scoped_is_shared_within_scope_and_reset(): void
    {
        $container = new Container();
        $container->scoped(SampleInterface::class, SampleService::class);

        $first = $container->make(SampleInterface::class);
        $second = $container->make(SampleInterface::class);
        $this->assertSame($first, $second);

        $container->forgetScopedInstances();

        $third = $container->make(SampleInterface::class);
        $this->assertNotSame($first, $third);
        $this->assertSame(2, SampleService::$instances);
    }

    public function test_instance_binding_returns_exact_object(): void
    {
        $container = new Container();
        $object = new SampleService();
        $container->instance(SampleInterface::class, $object);

        $this->assertSame($object, $container->make(SampleInterface::class));
    }

    public function test_closure_binding_receives_container_and_parameters(): void
    {
        $container = new Container();
        $container->bind('greeting', fn (Container $c, array $params): string => 'hello ' . ($params['name'] ?? 'world'));

        $this->assertSame('hello exora', $container->make('greeting', ['name' => 'exora']));
    }

    public function test_auto_wiring_resolves_dependencies(): void
    {
        $container = new Container();
        $container->bind(SampleInterface::class, SampleService::class);

        $service = $container->make(DependentService::class);

        $this->assertInstanceOf(SampleService::class, $service->service);
    }

    public function test_auto_wiring_uses_default_and_nullable(): void
    {
        $container = new Container();

        $this->assertSame('exora', $container->make(DefaultValueService::class)->name);
        $this->assertNull($container->make(OptionalDependency::class)->service);
    }

    public function test_auto_wiring_resolves_interface_without_binding_throws(): void
    {
        $container = new Container();

        $this->expectException(BindingResolutionException::class);
        $container->make(DependentService::class);
    }

    public function test_missing_class_throws_clear_exception(): void
    {
        $container = new Container();

        $this->expectException(BindingResolutionException::class);
        $this->expectExceptionMessage('does not exist');
        $container->make('App\\DoesNotExist');
    }

    public function test_abstract_class_cannot_be_instantiated(): void
    {
        $container = new Container();

        $this->expectException(BindingResolutionException::class);
        $this->expectExceptionMessage('not instantiable');
        $container->make(AbstractService::class);
    }

    public function test_circular_dependency_is_detected(): void
    {
        $container = new Container();

        $this->expectException(CircularDependencyException::class);
        $this->expectExceptionMessage('Circular dependency');
        $container->make(CyclicA::class);
    }

    public function test_has_and_get_and_alias(): void
    {
        $container = new Container();
        $container->bind(SampleInterface::class, SampleService::class);
        $container->alias(SampleInterface::class, 'sample');

        $this->assertTrue($container->has('sample'));
        $this->assertFalse($container->has('missing'));
        $this->assertInstanceOf(SampleService::class, $container->get('sample'));
        $this->assertInstanceOf(ContainerInterface::class, $container);
    }

    public function test_call_injects_dependencies_and_overrides(): void
    {
        $container = new Container();
        $container->bind(SampleInterface::class, SampleService::class);

        $result = $container->call(
            function (SampleInterface $service, int $number): int {
                return $number * 2;
            },
            ['number' => 21],
        );

        $this->assertSame(42, $result);
    }

    public function test_call_resolves_controller_string_and_class(): void
    {
        $container = new Container();
        $container->bind(SampleInterface::class, SampleService::class);

        $controller = new class () {
            public function show(SampleInterface $service, string $name): string
            {
                return 'hi ' . $name;
            }
        };

        $this->assertSame('hi exora', $container->call([$controller, 'show'], ['name' => 'exora']));
    }

    public function test_entry_not_found_exception_implements_psr_interface(): void
    {
        $this->assertInstanceOf(\Psr\Container\NotFoundExceptionInterface::class, new EntryNotFoundException('x'));
    }
}
