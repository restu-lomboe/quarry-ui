<?php

declare(strict_types=1);

namespace DeveloperAwam\Quarry\Console;

use DeveloperAwam\Quarry\Installer;
use Illuminate\Console\Command;

final class InitCommand extends Command
{
    use FormatsResults;

    protected $signature = 'quarry:init {--force : Overwrite an existing theme file}';

    protected $description = 'Install the UI theme (design tokens) and import it from your Tailwind CSS entry file';

    public function handle(Installer $installer): int
    {
        $theme = $installer->installTheme((bool) $this->option('force'));
        $this->components->twoColumnDetail($installer->cssPath(), $this->statusLabel($theme));

        if ($theme === 'exists') {
            $this->components->warn('The theme file already exists and was left untouched. Use --force to overwrite it.');
        }

        $entry = (string) config('quarry.paths.css_entry', 'resources/css/app.css');

        match ($installer->ensureCssImport($entry)) {
            'added' => $this->components->twoColumnDetail($entry, '<fg=green>import added</>'),
            'present' => $this->components->twoColumnDetail($entry, 'import already present'),
            default => $this->components->warn(sprintf(
                'Could not edit %s automatically. Add this line right after @import "tailwindcss": @import "%s";',
                $entry,
                $installer->importPath($entry),
            )),
        };

        if (! file_exists(config_path('quarry.php'))) {
            $this->callSilently('vendor:publish', ['--tag' => 'quarry-config']);
        }

        $this->newLine();
        $this->components->info('Ready. Add components with: php artisan quarry:add button');

        return self::SUCCESS;
    }
}
