<?php

declare(strict_types=1);

namespace DeveloperAwam\Quarry;

use InvalidArgumentException;
use RuntimeException;

/**
 * The catalogue of components shipped with the package (registry/registry.json).
 */
final class Registry
{
    /** @param array<string, array<string, mixed>> $components */
    public function __construct(private readonly array $components) {}

    public static function fromFile(string $path): self
    {
        $json = is_file($path) ? file_get_contents($path) : false;
        $data = $json === false ? null : json_decode($json, true);

        if (! is_array($data) || ! is_array($data['components'] ?? null)) {
            throw new RuntimeException("Invalid registry file: {$path}");
        }

        return new self($data['components']);
    }

    /** @return list<string> */
    public function names(): array
    {
        $names = array_keys($this->components);
        sort($names);

        return $names;
    }

    public function has(string $name): bool
    {
        return isset($this->components[$name]);
    }

    /**
     * @return array{name: string, type: string, version: string, status: string, description: string, dependencies: list<string>, files: list<string>, livewire: bool}
     */
    public function get(string $name): array
    {
        if (! $this->has($name)) {
            throw new InvalidArgumentException(sprintf(
                'Unknown component "%s". Available: %s.',
                $name,
                implode(', ', $this->names()),
            ));
        }

        $component = $this->components[$name];
        $type = (string) ($component['type'] ?? 'blade');

        return [
            'name' => $name,
            'type' => $type,
            'version' => (string) ($component['version'] ?? '0.0.0'),
            'status' => (string) ($component['status'] ?? 'stable'),
            'description' => (string) ($component['description'] ?? ''),
            'dependencies' => array_values($component['dependencies'] ?? []),
            'files' => array_values($component['files'] ?? []),
            'livewire' => $type === 'livewire',
        ];
    }

    /**
     * Expand names with their dependencies, dependencies first.
     *
     * @param  list<string>  $names
     * @return list<string>
     */
    public function resolve(array $names): array
    {
        $ordered = [];

        $visit = function (string $name, array $path) use (&$visit, &$ordered): void {
            if (in_array($name, $ordered, true)) {
                return;
            }

            if (in_array($name, $path, true)) {
                throw new InvalidArgumentException('Circular dependency: '.implode(' -> ', [...$path, $name]));
            }

            foreach ($this->get($name)['dependencies'] as $dependency) {
                $visit($dependency, [...$path, $name]);
            }

            $ordered[] = $name;
        };

        foreach ($names as $name) {
            $visit($name, []);
        }

        return $ordered;
    }
}
