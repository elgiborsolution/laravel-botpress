<?php

namespace ESolution\Botpress;

use ElgiborSolution\Support\Config\LegacyConfig;
use Illuminate\Support\ServiceProvider;

class BotpressServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__ . '/../config/botpress.php',
            'botpress'
        );

        // Stale config only warns while our own install command runs; everything else throws.
        LegacyConfig::installCommand('botpress', 'botpress:install');

        $this->app->singleton(BotpressService::class, function ($app) {
            return new BotpressService();
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Removed in 3.0 (UPGRADE.md): customized values fail loudly; maintenance commands only warn.
        LegacyConfig::assertAbsent('elgibor-solution/laravel-botpress', 'botpress', [
            // 2.x shipped env('BOTPRESS_ROUTE_PREFIX', 'botpress'): an untouched published file equals the resolved routes.prefix.
            'route_prefix' => ['moved to routes.prefix (env BOTPRESS_ROUTE_PREFIX unchanged)', config('botpress.routes.prefix')],
            'route_middleware' => ['moved to routes.middleware', ['api', 'auth:api']],
        ]);

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/botpress.php' => config_path('botpress.php'),
            ], 'botpress-config');

            // Fixed file names: re-publishing skips files that already exist instead of adding duplicates.
            $this->publishes([
                __DIR__ . '/../database/migrations/create_botpress_configs_table.php.stub' => database_path('migrations/2025_01_01_000000_create_botpress_configs_table.php'),
                __DIR__ . '/../database/migrations/create_botpress_conversations_table.php.stub' => database_path('migrations/2025_01_01_000001_create_botpress_conversations_table.php'),
            ], 'botpress-migrations');

            $this->commands([Console\EncryptConfigCommand::class, Console\InstallCommand::class]);
        }

        $this->loadRoutesFrom(__DIR__ . '/../routes/api.php');
    }
}
