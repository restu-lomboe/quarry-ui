<?php

declare(strict_types=1);

namespace DeveloperAwam\Quarry;

use RuntimeException;

/**
 * quarry-lock.json: which components are installed, at which version, and the hash of
 * each file exactly as it was written. A different hash on disk means "you edited it".
 */
final class Lockfile
{
    /** @var array<string, array{version: string, files: array<string, string>}> */
    private array $components = [];

    public function __construct(private readonly string $path)
    {
        if (is_file($path)) {
            $data = json_decode((string) file_get_contents($path), true);
            $this->components = is_array($data['components'] ?? null) ? $data['components'] : [];
        }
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

    public function version(string $name): ?string
    {
        return $this->components[$name]['version'] ?? null;
    }

    public function hash(string $name, string $file): ?string
    {
        return $this->components[$name]['files'][$file] ?? null;
    }

    /** @param array<string, string> $files relative path => hash */
    public function set(string $name, string $version, array $files): void
    {
        ksort($files);
        $this->components[$name] = ['version' => $version, 'files' => $files];
    }

    public function save(): void
    {
        ksort($this->components);

        $json = json_encode(
            ['components' => $this->components],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );

        if (file_put_contents($this->path, $json."\n") === false) {
            throw new RuntimeException("Could not write {$this->path}");
        }
    }
}
