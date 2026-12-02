<?php

declare(strict_types=1);

namespace DeveloperAwam\Quarry\Console;

use DeveloperAwam\Quarry\Installer;
use Illuminate\Console\Command;
use InvalidArgumentException;

use function Laravel\Prompts\multiselect;

final class AddCommand extends Command
{
    use FormatsResults;

    protected $signature = 'quarry:add
        {components?* : Components to add (dependencies are added automatically)}
        {--force : Overwrite files that already exist}';

    protected $description = 'Copy components into your application';

    public function handle(Installer $installer): int
    {
        $registry = $installer->registry();
        $names = array_values(array_unique((array) $this->argument('components')));

        if ($names === []) {
            if (! $this->input->isInteractive()) {
                $this->components->error('Specify at least one component. See: php artisan quarry:list');

                return self::FAILURE;
            }

            $options = [];
            foreach ($registry->names() as $name) {
                $options[$name] = $name.' - '.$registry->get($name)['description'];
            }

            $names = multiselect(label: 'Which components do you want to add?', options: $options, required: true);
        }

        try {
            $order = $registry->resolve($names);
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $dependencies = array_values(array_diff($order, $names));
        if ($dependencies !== []) {
            $this->components->info('Also adding required components: '.implode(', ', $dependencies));
        }

        $results = $installer->add($names, (bool) $this->option('force'));
        $this->printResults($results);
        $this->newLine();

        foreach ($order as $name) {
            $status = $registry->get($name)['status'];
            if ($status !== 'stable') {
                $this->components->warn("\"{$name}\" is marked as {$status} and may not be ready to use yet.");
            }
        }

        if (in_array('exists', array_column($results, 'status'), true)) {
            $this->components->warn('Some files already exist and were left untouched. Compare with quarry:diff <component>, or re-run with --force.');
        }

        if (! $installer->themeInstalled()) {
            $this->components->warn('Theme not found. Run php artisan quarry:init so the components get their colours.');
        }

        return self::SUCCESS;
    }
}
