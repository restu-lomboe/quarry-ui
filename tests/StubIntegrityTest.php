<?php

declare(strict_types=1);

namespace DeveloperAwam\Quarry\Tests;

use DeveloperAwam\Quarry\Registry;
use PHPUnit\Framework\TestCase;

/**
 * Cheap guards for the Blade stubs. They cannot render here (no Laravel), so these
 * catch the mistakes that are easy to make by hand: orphan files, forgotten
 * dependencies and unbalanced directives.
 */
final class StubIntegrityTest extends TestCase
{
    private const STUBS = __DIR__.'/../stubs/components';

    public function testEveryRegistryFileHasAStubAndEveryStubIsRegistered(): void
    {
        $registry = Registry::fromFile(__DIR__.'/../registry/registry.json');
        $registered = [];

        foreach ($registry->names() as $name) {
            foreach ($registry->get($name)['files'] as $file) {
                $registered[] = $file;
                $this->assertFileExists(self::STUBS.'/'.$file.'.stub', "{$name}: missing stub for {$file}");
            }
        }

        $onDisk = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::STUBS, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $onDisk[] = substr(str_replace('\\', '/', substr($file->getPathname(), strlen(self::STUBS) + 1)), 0, -5);
        }

        sort($registered);
        sort($onDisk);
        $this->assertSame($registered, $onDisk, 'Stubs and registry files differ');
    }

    public function testComponentsOnlyUseComponentsTheyDeclareAsDependencies(): void
    {
        $registry = Registry::fromFile(__DIR__.'/../registry/registry.json');

        foreach ($registry->names() as $name) {
            $used = [];
            foreach ($registry->get($name)['files'] as $file) {
                $stub = (string) file_get_contents(self::STUBS.'/'.$file.'.stub');
                preg_match_all('/<(?:x|livewire:)-?__PREFIX__\.([a-z-]+)/', $stub, $m);
                $used = [...$used, ...$m[1]];
            }

            $declared = $registry->get($name)['dependencies'];
            foreach (array_unique($used) as $dependency) {
                if ($dependency === $name) {
                    continue; // a component mentioning itself (e.g. in a comment) is not a dependency
                }

                $this->assertContains($dependency, $declared, "{$name} uses <x-__PREFIX__.{$dependency}> but does not declare it");
            }
        }
    }

    public function testBladeDirectivesAreBalanced(): void
    {
        $pairs = [
            '/@if\s*\(/' => '/@endif\b/',
            '/@isset\s*\(/' => '/@endisset\b/',
            '/@php\b/' => '/@endphp\b/',
            '/@foreach\s*\(/' => '/@endforeach\b/',
            '/@assets\b/' => '/@endassets\b/',
            '/@script\b/' => '/@endscript\b/',
            '/\{\{/' => '/\}\}/',
            '/\{!!/' => '/!!\}/',
        ];

        foreach (glob(self::STUBS.'/*.stub') as $path) {
            $stub = (string) file_get_contents($path);

            foreach ($pairs as $open => $close) {
                $this->assertSame(
                    preg_match_all($open, $stub),
                    preg_match_all($close, $stub),
                    basename($path)." has unbalanced {$open}",
                );
            }
        }
    }

    public function testStubsDoNotUseHardcodedColours(): void
    {
        foreach (glob(self::STUBS.'/*.stub') as $path) {
            $this->assertDoesNotMatchRegularExpression(
                '/\b(?:bg|text|border|ring)-(?:slate|gray|zinc|neutral|stone|red|green|blue|amber|white)\b/',
                (string) file_get_contents($path),
                basename($path).' should use theme tokens, not raw palette colours',
            );
        }
    }

    public function testStubsDoNotUseFontAwesomeOrTheOldCustomTokens(): void
    {
        foreach (glob(self::STUBS.'/*.stub') as $path) {
            $this->assertDoesNotMatchRegularExpression(
                '/\bfa-(?:solid|regular|brands|spin)\b|\b(?:border-line|bg-surface(?:-2)?|text-ink|text-mist|text-amber|bg-card)\b|focus:ring-amber/',
                (string) file_get_contents($path),
                basename($path).' still uses a Font Awesome icon or a token that Quarry does not define',
            );
        }
    }

    public function testThemeHidesCloakedElementsWhenStubsUseXCloak(): void
    {
        $theme = (string) file_get_contents(__DIR__.'/../stubs/theme/quarry.css.stub');

        foreach (glob(self::STUBS.'/*.stub') as $path) {
            if (str_contains((string) file_get_contents($path), 'x-cloak')) {
                $this->assertStringContainsString('[x-cloak]', $theme, basename($path).' uses x-cloak but the theme has no rule for it');
            }
        }
    }

    public function testLivewireComponentsAreSingleFileComponents(): void
    {
        $registry = Registry::fromFile(__DIR__.'/../registry/registry.json');
        $found = 0;

        foreach ($registry->names() as $name) {
            $component = $registry->get($name);
            if (! $component['livewire']) {
                continue;
            }

            $found++;
            foreach ($component['files'] as $file) {
                $stub = (string) file_get_contents(self::STUBS.'/'.$file.'.stub');
                $this->assertStringStartsWith('<?php', $stub, "{$name} must start with a PHP block");
                $this->assertMatchesRegularExpression('/new class extends Component/', $stub, "{$name} is not a single-file component");
                $this->assertStringContainsString('#[Modelable]', $stub, "{$name} must support wire:model");
            }
        }

        $this->assertGreaterThanOrEqual(2, $found, 'select and editor should be Livewire components');
    }

    public function testSelectReadsItsAllowlistFromTheQuarryConfig(): void
    {
        $select = (string) file_get_contents(self::STUBS.'/select.blade.php.stub');

        $this->assertStringContainsString("config('quarry.select.allowed_models'", $select);
        $this->assertStringNotContainsString("config('advanced-select", $select);
    }

    public function testSelectSupportsMultipleValues(): void
    {
        $select = (string) file_get_contents(self::STUBS.'/select.blade.php.stub');

        $this->assertStringContainsString('public bool $multiple = false;', $select);
        $this->assertStringContainsString('public array $selectedLabels = [];', $select);
        $this->assertStringContainsString('public function selectedLabelsResolved(): array', $select);
        $this->assertStringContainsString('public function removeSelected($key): void', $select);
        $this->assertStringContainsString('aria-multiselectable', $select);
        $this->assertStringContainsString("this.\$wire.set('value', this.selected.map", $select);
    }

    public function testEditorDoesNotLoadStoredHtmlThroughInnerHtml(): void
    {
        $editor = (string) file_get_contents(self::STUBS.'/editor.blade.php.stub');

        $this->assertStringContainsString('clipboard.convert', $editor);
        $this->assertDoesNotMatchRegularExpression('/root\.innerHTML\s*=(?!=)/', $editor);
    }

    public function testEditorCanSkipItsCdnLoader(): void
    {
        $editor = (string) file_get_contents(self::STUBS.'/editor.blade.php.stub');

        $this->assertStringContainsString("config('quarry.editor.load_quill', true)", $editor);
    }

    public function testEditorToolbarButtonsAreSafeInsideForms(): void
    {
        $editor = (string) file_get_contents(self::STUBS.'/editor.blade.php.stub');

        $this->assertDoesNotMatchRegularExpression('/<button(?![^>]*\btype=)/', $editor);
    }

    public function testEditorDoesNotClipQuillPopovers(): void
    {
        $editor = (string) file_get_contents(self::STUBS.'/editor.blade.php.stub');

        $this->assertStringNotContainsString('overflow-hidden', $editor);
    }

    public function testEditorKeepsQuillOutOfAlpineReactiveState(): void
    {
        $editor = (string) file_get_contents(self::STUBS.'/editor.blade.php.stub');

        $this->assertStringContainsString('this.$refs.editor._quill = quill', $editor);
        $this->assertStringNotContainsString('this.quill', $editor);
    }

    public function testEditorXDataAttributeHasNoRawDoubleQuotes(): void
    {
        $editor = (string) file_get_contents(self::STUBS.'/editor.blade.php.stub');

        $start = strpos($editor, 'x-data="');
        $end = strpos($editor, '}"', $start);

        $this->assertNotFalse($start);
        $this->assertNotFalse($end);

        $xData = substr($editor, $start + 8, $end - $start - 8);

        $this->assertStringNotContainsString('"', $xData);
    }
}
