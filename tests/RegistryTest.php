<?php

declare(strict_types=1);

namespace DeveloperAwam\Quarry\Tests;

use DeveloperAwam\Quarry\Registry;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class RegistryTest extends TestCase
{
    public function testResolvePutsDependenciesFirstWithoutDuplicates(): void
    {
        $registry = new Registry([
            'a' => ['dependencies' => ['b', 'c']],
            'b' => ['dependencies' => ['c']],
            'c' => [],
            'd' => ['dependencies' => ['c']],
        ]);

        $this->assertSame(['c', 'b', 'a', 'd'], $registry->resolve(['a', 'd']));
    }

    public function testUnknownComponentListsAvailableOnes(): void
    {
        $registry = new Registry(['a' => [], 'b' => []]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Available: a, b');
        $registry->resolve(['nope']);
    }

    public function testCircularDependenciesAreRejected(): void
    {
        $registry = new Registry(['a' => ['dependencies' => ['b']], 'b' => ['dependencies' => ['a']]]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Circular dependency: a -> b -> a');
        $registry->resolve(['a']);
    }

    public function testShippedRegistryIsConsistent(): void
    {
        $registry = Registry::fromFile(__DIR__.'/../registry/registry.json');

        $this->assertNotEmpty($registry->names());

        foreach ($registry->names() as $name) {
            $component = $registry->get($name);
            $this->assertNotEmpty($component['files'], "{$name} has no files");

            foreach ($component['dependencies'] as $dependency) {
                $this->assertTrue($registry->has($dependency), "{$name} depends on unknown {$dependency}");
            }

            $registry->resolve([$name]); // no cycles
        }
    }
}
