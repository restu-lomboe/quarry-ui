<?php

declare(strict_types=1);

namespace DeveloperAwam\Quarry\Console;

use DeveloperAwam\Quarry\Installer;
use Illuminate\Console\Command;
use InvalidArgumentException;

final class UpdateCommand extends Command
{
    use FormatsResults;

    protected $signature = 'quarry:update
        {components?* : Components to update (default: all installed)}
        {--force : Overwrite files even if you edited them}';

    protected $description = 'Update installed components. Files you edited are never overwritten unless --force is used';

    public function handle(Installer $installer): int
    {
        try {
            $results = $installer->update(
                array_values(array_unique((array) $this->argument('components'))),
                (bool) $this->option('force'),
            );
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        if ($results === []) {
            $this->components->info('No components installed yet. Try: php artisan quarry:add button');

            return self::SUCCESS;
        }

        $this->printResults($results);
        $this->newLine();

        if (in_array('modified', array_column($results, 'status'), true)) {
            $this->components->warn('Some files have local changes and were skipped. See the differences with quarry:diff <component>, or use --force.');
        }

        return self::SUCCESS;
    }
}
