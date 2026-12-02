<?php

declare(strict_types=1);

namespace DeveloperAwam\Quarry\Tests;

use DeveloperAwam\Quarry\Installer;
use DeveloperAwam\Quarry\Registry;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class InstallerTest extends TestCase
{
    private string $app;

    private string $stubs;

    protected function setUp(): void
    {
        $this->app = sys_get_temp_dir().'/ui-app-'.uniqid();
        $this->stubs = sys_get_temp_dir().'/ui-stubs-'.uniqid();
        mkdir($this->app, 0775, true);
        self::copyDir(__DIR__.'/../stubs', $this->stubs);
    }

    protected function tearDown(): void
    {
        self::removeDir($this->app);
        self::removeDir($this->stubs);
    }

    public function testAddsComponentWithItsDependenciesInOrder(): void
    {
        $results = $this->installer()->add(['input']);

        $this->assertSame(['field', 'input'], array_values(array_unique(array_column($results, 'component'))));
        $this->assertFileExists($this->app.'/resources/views/components/ui/field.blade.php');
        $this->assertFileExists($this->app.'/resources/views/components/ui/input.blade.php');
    }

    public function testPrefixTokenIsReplacedInsideStubs(): void
    {
        $this->installer(prefix: 'acme')->add(['input']);

        $input = (string) file_get_contents($this->app.'/resources/views/components/acme/input.blade.php');
        $this->assertStringContainsString('<x-acme.field', $input);
        $this->assertStringNotContainsString('__PREFIX__', $input);
    }

    public function testEveryShippedComponentInstallsCleanly(): void
    {
        $installer = $this->installer();
        $installer->add($installer->registry()->names());

        foreach ($installer->registry()->names() as $name) {
            $this->assertSame('up-to-date', $installer->status($name), $name);
        }

        $this->assertFileExists($this->app.'/quarry-lock.json');
        $this->assertStringNotContainsString('__PREFIX__', $this->allInstalledContent());
    }

    public function testLivewireComponentsGetTheLightningBoltOnlyWhenEnabled(): void
    {
        $this->installer()->add(['select']);
        $this->assertFileExists($this->app.'/resources/views/components/ui/⚡select.blade.php');

        $other = sys_get_temp_dir().'/ui-app-'.uniqid();
        mkdir($other, 0775, true);
        (new Installer(Registry::fromFile(__DIR__.'/../registry/registry.json'), $other, $this->stubs, livewireEmoji: false))->add(['select']);
        $this->assertFileExists($other.'/resources/views/components/ui/select.blade.php');
        self::removeDir($other);
    }

    public function testSelectAndEditorInstallAsLivewireSingleFileComponents(): void
    {
        $installer = $this->installer();
        $results = $installer->add(['select', 'editor']);

        $this->assertSame(['created', 'created'], array_column($results, 'status'));
        $this->assertFileExists($this->app.'/resources/views/components/ui/⚡select.blade.php');
        $this->assertFileExists($this->app.'/resources/views/components/ui/⚡editor.blade.php');
        $this->assertSame('up-to-date', $installer->status('editor'));
    }

    public function testAddingTwiceChangesNothing(): void
    {
        $installer = $this->installer();
        $installer->add(['button']);
        $second = $installer->add(['button']);

        $this->assertSame(['unchanged'], array_column($second, 'status'));
    }

    public function testYourEditsAreKeptUnlessForced(): void
    {
        $installer = $this->installer();
        $installer->add(['button']);
        $path = $this->app.'/resources/views/components/ui/button.blade.php';
        file_put_contents($path, "my own button\n");

        $this->assertSame('modified', $installer->status('button'));
        $this->assertSame(['exists'], array_column($installer->add(['button']), 'status'));
        $this->assertSame("my own button\n", file_get_contents($path));

        $this->assertSame(['overwritten'], array_column($installer->add(['button'], force: true), 'status'));
        $this->assertSame('up-to-date', $installer->status('button'));
    }

    public function testUpdateOverwritesUntouchedFilesAndSkipsEditedOnes(): void
    {
        $installer = $this->installer();
        $installer->add(['button', 'badge']);

        file_put_contents($this->app.'/resources/views/components/ui/badge.blade.php', "edited badge\n");
        file_put_contents($this->stubs.'/components/button.blade.php.stub', "new button\n", FILE_APPEND);
        file_put_contents($this->stubs.'/components/badge.blade.php.stub', "new badge\n", FILE_APPEND);

        $this->assertSame('update-available', $installer->status('button'));

        $byComponent = [];
        foreach ($installer->update() as $result) {
            $byComponent[$result['component']] = $result['status'];
        }

        $this->assertSame('updated', $byComponent['button']);
        $this->assertSame('modified', $byComponent['badge']);
        $this->assertSame("edited badge\n", file_get_contents($this->app.'/resources/views/components/ui/badge.blade.php'));
        $this->assertStringEndsWith("new button\n", (string) file_get_contents($this->app.'/resources/views/components/ui/button.blade.php'));
    }

    public function testUpdateRejectsComponentsThatAreNotInstalled(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->installer()->update(['button']);
    }

    public function testDeletedFilesAreNotBroughtBackByUpdate(): void
    {
        $installer = $this->installer();
        $installer->add(['badge']);
        unlink($this->app.'/resources/views/components/ui/badge.blade.php');

        $this->assertSame('missing', $installer->status('badge'));
        $this->assertSame(['missing'], array_column($installer->update(), 'status'));
        $this->assertFileDoesNotExist($this->app.'/resources/views/components/ui/badge.blade.php');
    }

    public function testDiffReportsMissingIdenticalAndDifferent(): void
    {
        $installer = $this->installer();
        $this->assertSame('missing', $installer->diff('button')[0]['state']);

        $installer->add(['button']);
        $this->assertSame('identical', $installer->diff('button')[0]['state']);

        file_put_contents($this->app.'/resources/views/components/ui/button.blade.php', "different\n");
        $diff = $installer->diff('button')[0];
        $this->assertSame('different', $diff['state']);
        $this->assertStringContainsString('-different', $diff['diff']);
    }

    public function testLockFileRecordsVersionsAndHashes(): void
    {
        $this->installer()->add(['button']);

        $lock = json_decode((string) file_get_contents($this->app.'/quarry-lock.json'), true);
        $this->assertSame('0.1.0', $lock['components']['button']['version']);
        $this->assertStringStartsWith('sha256:', $lock['components']['button']['files']['resources/views/components/ui/button.blade.php']);
    }

    public function testThemeAndCssImport(): void
    {
        $installer = $this->installer();
        $this->assertSame('created', $installer->installTheme());
        $this->assertSame('unchanged', $installer->installTheme());
        $this->assertFileExists($this->app.'/resources/css/quarry.css');

        file_put_contents($this->app.'/resources/css/quarry.css', '/* mine */');
        $this->assertSame('exists', $installer->installTheme());
        $this->assertSame('/* mine */', file_get_contents($this->app.'/resources/css/quarry.css'));
        $this->assertSame('overwritten', $installer->installTheme(force: true));

        $this->assertSame('missing-entry', $installer->ensureCssImport('resources/css/app.css'));

        file_put_contents($this->app.'/resources/css/app.css', "body {}\n");
        $this->assertSame('no-tailwind-import', $installer->ensureCssImport('resources/css/app.css'));

        file_put_contents($this->app.'/resources/css/app.css', "@import \"tailwindcss\";\n\n@source \"../views\";\n");
        $this->assertSame('added', $installer->ensureCssImport('resources/css/app.css'));
        $this->assertSame('present', $installer->ensureCssImport('resources/css/app.css'));

        $css = (string) file_get_contents($this->app.'/resources/css/app.css');
        $this->assertStringStartsWith("@import \"tailwindcss\";\n@import \"./quarry.css\";\n", $css);
        $this->assertSame(1, substr_count($css, './quarry.css'));
    }

    public function testImportPathIsRelativeToTheEntryFile(): void
    {
        $installer = $this->installer();

        $this->assertSame('./quarry.css', $installer->importPath('resources/css/app.css'));
        $this->assertSame('../css/quarry.css', $installer->importPath('resources/styles/app.css'));
        $this->assertSame('./resources/css/quarry.css', $installer->importPath('app.css'));
    }

    public function testInvalidPrefixIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->installer(prefix: '../evil');
    }

    private function installer(string $prefix = 'ui'): Installer
    {
        return new Installer(Registry::fromFile(__DIR__.'/../registry/registry.json'), $this->app, $this->stubs, prefix: $prefix);
    }

    private function allInstalledContent(): string
    {
        $content = '';
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->app.'/resources', \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $content .= (string) file_get_contents($file->getPathname());
        }

        return $content;
    }

    private static function copyDir(string $from, string $to): void
    {
        mkdir($to, 0775, true);
        foreach (scandir($from) as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            is_dir("$from/$item") ? self::copyDir("$from/$item", "$to/$item") : copy("$from/$item", "$to/$item");
        }
    }

    private static function removeDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            is_dir("$dir/$item") ? self::removeDir("$dir/$item") : unlink("$dir/$item");
        }
        rmdir($dir);
    }
}
