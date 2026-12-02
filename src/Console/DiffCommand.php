<?php

declare(strict_types=1);

namespace DeveloperAwam\Quarry\Console;

use DeveloperAwam\Quarry\Installer;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Symfony\Component\Console\Formatter\OutputFormatter;

final class DiffCommand extends Command
{
    protected $signature = 'quarry:diff {component : Component to compare}';

    protected $description = 'Show how your copy of a component differs from the package version';

    public function handle(Installer $installer): int
    {
        try {
            $files = $installer->diff((string) $this->argument('component'));
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->line('<fg=red>- your file</>   <fg=green>+ package version</>');

        foreach ($files as $file) {
            $this->newLine();
            $this->line("<options=bold>{$file['file']}</>");

            if ($file['state'] === 'missing') {
                $this->components->warn('Not found in your application.');

                continue;
            }

            if ($file['state'] === 'identical') {
                $this->line('  <fg=green>identical</>');

                continue;
            }

            foreach (explode("\n", $file['diff']) as $line) {
                $escaped = OutputFormatter::escape($line);
                $this->line(match ($line[0] ?? '') {
                    '-' => "<fg=red>{$escaped}</>",
                    '+' => "<fg=green>{$escaped}</>",
                    default => $escaped,
                });
            }
        }

        return self::SUCCESS;
    }
}
