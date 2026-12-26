<?php

namespace ESolution\Botpress;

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

        $this->app->singleton(BotpressService::class, function ($app) {
            return new BotpressService();
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/botpress.php' => config_path('botpress.php'),
            ], 'botpress-config');

            // Fixed file names: re-publishing skips files that already exist instead of adding duplicates.
            $this->publishes([
                __DIR__ . '/../database/migrations/create_botpress_configs_table.php.stub' => database_path('migrations/2025_01_01_000000_create_botpress_configs_table.php'),
                __DIR__ . '/../database/migrations/create_botpress_conversations_table.php.stub' => database_path('migrations/2025_01_01_000001_create_botpress_conversations_table.php'),
            ], 'botpress-migrations');

            $this->commands([Console\EncryptConfigCommand::class]);
        }

        $this->loadRoutesFrom(__DIR__ . '/../routes/api.php');
    }
}
