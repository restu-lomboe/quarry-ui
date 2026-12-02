<?php

declare(strict_types=1);

namespace DeveloperAwam\Quarry\Console;

use DeveloperAwam\Quarry\Installer;
use Illuminate\Console\Command;

final class ListCommand extends Command
{
    use FormatsResults;

    protected $signature = 'quarry:list';

    protected $description = 'List available components and their state in this application';

    public function handle(Installer $installer): int
    {
        $registry = $installer->registry();
        $rows = [];

        foreach ($registry->names() as $name) {
            $component = $registry->get($name);
            $rows[] = [
                $name,
                $component['type'],
                $component['version'],
                $component['status'],
                $this->statusLabel($installer->status($name)),
            ];
        }

        $this->table(['Component', 'Type', 'Version', 'Maturity', 'In this app'], $rows);

        return self::SUCCESS;
    }
}
