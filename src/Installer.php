<?php

declare(strict_types=1);

namespace DeveloperAwam\Quarry;

use InvalidArgumentException;
use RuntimeException;

/**
 * Copies component stubs into an application and records them in quarry-lock.json.
 *
 * Deliberately framework-agnostic (plain files only) so it can be tested without Laravel.
 */
final class Installer
{
    public const THEME_STUB = 'theme/quarry.css.stub';

    private string $basePath;

    private string $componentsPath;

    private string $cssPath;

    private Lockfile $lock;

    public function __construct(
        private readonly Registry $registry,
        string $basePath,
        private readonly string $stubsPath,
        private readonly string $prefix = 'ui',
        string $componentsPath = 'resources/views/components',
        string $cssPath = 'resources/css/quarry.css',
        private readonly bool $livewireEmoji = true,
        ?Lockfile $lock = null,
    ) {
        if (! preg_match('/^[a-z][a-z0-9-]*$/', $prefix)) {
            throw new InvalidArgumentException("Invalid prefix \"{$prefix}\". Use lowercase letters, numbers and dashes.");
        }

        $this->basePath = rtrim($basePath, '/\\');
        $this->componentsPath = trim($componentsPath, '/\\');
        $this->cssPath = trim($cssPath, '/\\');
        $this->lock = $lock ?? new Lockfile($this->basePath.'/quarry-lock.json');
    }

    public function registry(): Registry
    {
        return $this->registry;
    }

    public function lock(): Lockfile
    {
        return $this->lock;
    }

    public function prefix(): string
    {
        return $this->prefix;
    }

    public function cssPath(): string
    {
        return $this->cssPath;
    }

    /** Destination of a registry file, relative to the base path. */
    public function target(string $file, bool $livewire): string
    {
        if (str_contains($file, '..')) {
            throw new InvalidArgumentException("Invalid component file: {$file}");
        }

        $segments = explode('/', $file);

        // Livewire 4 marks view-based components with a lightning bolt on the first path segment
        // (file name for single-file, directory name for multi-file components).
        if ($livewire && $this->livewireEmoji) {
            $segments[0] = '⚡'.$segments[0];
        }

        return $this->componentsPath.'/'.$this->prefix.'/'.implode('/', $segments);
    }

    /**
     * Add components (and their dependencies). Existing files are left alone unless $force.
     *
     * @param  list<string>  $names
     * @return list<array{component: string, file: string, status: string}>
     */
    public function add(array $names, bool $force = false): array
    {
        $results = [];

        foreach ($this->registry->resolve($names) as $name) {
            array_push($results, ...$this->sync($name, 'add', $force));
        }

        $this->lock->save();

        return $results;
    }

    /**
     * Bring installed components up to date. Files you edited are never overwritten unless $force.
     *
     * @param  list<string>  $names  empty = every installed component
     * @return list<array{component: string, file: string, status: string}>
     */
    public function update(array $names = [], bool $force = false): array
    {
        if ($names === []) {
            $names = array_values(array_filter($this->lock->names(), fn (string $n) => $this->registry->has($n)));
        }

        foreach ($names as $name) {
            if (! $this->lock->has($name)) {
                throw new InvalidArgumentException("Component \"{$name}\" is not installed. Use quarry:add {$name}.");
            }
        }

        $results = [];

        foreach ($this->registry->resolve($names) as $name) {
            $mode = $this->lock->has($name) ? 'update' : 'add';
            array_push($results, ...$this->sync($name, $mode, $force));
        }

        $this->lock->save();

        return $results;
    }

    /** available | up-to-date | update-available | modified | missing */
    public function status(string $name): string
    {
        if (! $this->lock->has($name)) {
            return 'available';
        }

        $component = $this->registry->get($name);
        $modified = $update = false;

        foreach ($component['files'] as $file) {
            $rel = $this->target($file, $component['livewire']);
            $current = $this->read($rel);

            if ($current === null) {
                return 'missing';
            }

            $cur = self::hash($current);
            if ($cur === self::hash($this->render('components/'.$file.'.stub'))) {
                continue;
            }

            $locked = $this->lock->hash($name, $rel);
            if ($locked === null || $cur !== $locked) {
                $modified = true;
            } else {
                $update = true;
            }
        }

        return $modified ? 'modified' : ($update ? 'update-available' : 'up-to-date');
    }

    /**
     * Compare your files with the package version ("-" = your file, "+" = package).
     *
     * @return list<array{file: string, state: string, diff: string}>
     */
    public function diff(string $name): array
    {
        $component = $this->registry->get($name);
        $out = [];

        foreach ($component['files'] as $file) {
            $rel = $this->target($file, $component['livewire']);
            $current = $this->read($rel);

            if ($current === null) {
                $out[] = ['file' => $rel, 'state' => 'missing', 'diff' => ''];

                continue;
            }

            $diff = LineDiff::unified($current, $this->render('components/'.$file.'.stub'));
            $out[] = ['file' => $rel, 'state' => $diff === '' ? 'identical' : 'different', 'diff' => $diff];
        }

        return $out;
    }

    /** created | unchanged | overwritten | exists */
    public function installTheme(bool $force = false): string
    {
        $content = $this->render(self::THEME_STUB);
        $current = $this->read($this->cssPath);

        if ($current === null) {
            $this->write($this->cssPath, $content);

            return 'created';
        }

        if ($current === $content) {
            return 'unchanged';
        }

        if ($force) {
            $this->write($this->cssPath, $content);

            return 'overwritten';
        }

        return 'exists';
    }

    public function themeInstalled(): bool
    {
        return is_file($this->basePath.'/'.$this->cssPath);
    }

    /** The @import path that $entry (e.g. resources/css/app.css) needs to load the theme. */
    public function importPath(string $entry): string
    {
        $entry = trim($entry, '/\\');
        $dir = dirname($entry);
        $from = $dir === '.' ? [] : explode('/', $dir);
        $to = explode('/', $this->cssPath);

        while ($from !== [] && count($to) > 1 && $from[0] === $to[0]) {
            array_shift($from);
            array_shift($to);
        }

        $path = str_repeat('../', count($from)).implode('/', $to);

        return str_starts_with($path, '.') ? $path : './'.$path;
    }

    /** added | present | missing-entry | no-tailwind-import */
    public function ensureCssImport(string $entry): string
    {
        $entry = trim($entry, '/\\');
        $css = $this->read($entry);

        if ($css === null) {
            return 'missing-entry';
        }

        $import = $this->importPath($entry);

        if (preg_match('/@import\s+["\']'.preg_quote($import, '/').'["\']/', $css)) {
            return 'present';
        }

        $updated = preg_replace_callback(
            '/^@import\s+["\']tailwindcss["\'];?[^\n]*(?:\n|$)/m',
            fn (array $m) => rtrim($m[0], "\n")."\n@import \"{$import}\";\n",
            $css,
            1,
            $count,
        );

        if ($count === 0 || $updated === null) {
            return 'no-tailwind-import';
        }

        $this->write($entry, $updated);

        return 'added';
    }

    /**
     * @param  'add'|'update'  $mode
     * @return list<array{component: string, file: string, status: string}>
     */
    private function sync(string $name, string $mode, bool $force): array
    {
        $component = $this->registry->get($name);
        $results = [];
        $hashes = [];
        $allSynced = true;

        foreach ($component['files'] as $file) {
            $rel = $this->target($file, $component['livewire']);
            $content = $this->render('components/'.$file.'.stub');
            $new = self::hash($content);
            $locked = $this->lock->hash($name, $rel);
            $current = $this->read($rel);
            $cur = $current === null ? null : self::hash($current);

            if ($cur === null && $mode === 'update' && $locked !== null) {
                $status = 'missing'; // deleted on purpose? leave it alone
            } elseif ($cur === null) {
                $this->write($rel, $content);
                $status = 'created';
            } elseif ($cur === $new) {
                $status = 'unchanged';
            } elseif ($force) {
                $this->write($rel, $content);
                $status = 'overwritten';
            } elseif ($mode === 'update' && $locked !== null && $cur === $locked) {
                $this->write($rel, $content);
                $status = 'updated';
            } else {
                $status = $mode === 'update' ? 'modified' : 'exists';
            }

            if (in_array($status, ['created', 'unchanged', 'overwritten', 'updated'], true)) {
                $hashes[$rel] = $new;
            } else {
                $allSynced = false;
                if ($locked !== null) {
                    $hashes[$rel] = $locked;
                }
            }

            $results[] = ['component' => $name, 'file' => $rel, 'status' => $status];
        }

        if ($hashes !== []) {
            $version = $allSynced ? $component['version'] : ($this->lock->version($name) ?? $component['version']);
            $this->lock->set($name, $version, $hashes);
        }

        return $results;
    }

    private function render(string $stub): string
    {
        $path = $this->stubsPath.'/'.$stub;
        $content = is_file($path) ? file_get_contents($path) : false;

        if ($content === false) {
            throw new RuntimeException("Missing stub: {$stub}");
        }

        return str_replace('__PREFIX__', $this->prefix, $content);
    }

    private function read(string $relative): ?string
    {
        $path = $this->basePath.'/'.$relative;

        return is_file($path) ? (string) file_get_contents($path) : null;
    }

    private function write(string $relative, string $content): void
    {
        $path = $this->basePath.'/'.$relative;
        $dir = dirname($path);

        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new RuntimeException("Could not create directory {$dir}");
        }

        if (file_put_contents($path, $content) === false) {
            throw new RuntimeException("Could not write {$relative}");
        }
    }

    private static function hash(string $content): string
    {
        return 'sha256:'.hash('sha256', $content);
    }
}
