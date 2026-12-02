<?php

declare(strict_types=1);

namespace DeveloperAwam\Quarry;

use DeveloperAwam\Quarry\Console\AddCommand;
use DeveloperAwam\Quarry\Console\DiffCommand;
use DeveloperAwam\Quarry\Console\InitCommand;
use DeveloperAwam\Quarry\Console\ListCommand;
use DeveloperAwam\Quarry\Console\UpdateCommand;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Support\ServiceProvider;

final class QuarryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/quarry.php', 'quarry');

        $this->app->singleton(Installer::class, function (Application $app): Installer {
            $config = $app['config'];
            $emoji = $config->get('quarry.livewire.emoji');

            return new Installer(
                registry: Registry::fromFile(__DIR__.'/../registry/registry.json'),
                basePath: $app->basePath(),
                stubsPath: __DIR__.'/../stubs',
                prefix: (string) $config->get('quarry.prefix', 'ui'),
                componentsPath: (string) $config->get('quarry.paths.components', 'resources/views/components'),
                cssPath: (string) $config->get('quarry.paths.css', 'resources/css/quarry.css'),
                livewireEmoji: $emoji === null
                    ? (bool) $config->get('livewire.make_command.emoji', true)
                    : (bool) $emoji,
            );
        });
    }

    public function boot(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/quarry.php' => config_path('quarry.php'),
        ], 'quarry-config');

        $this->commands([
            InitCommand::class,
            AddCommand::class,
            ListCommand::class,
            DiffCommand::class,
            UpdateCommand::class,
        ]);

        AboutCommand::add('Quarry', static fn (): array => [
            'Prefix' => (string) config('quarry.prefix'),
            'Installed' => implode(', ', app(Installer::class)->lock()->names()) ?: 'none',
        ]);
    }
}
