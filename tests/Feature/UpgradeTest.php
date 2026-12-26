<?php

namespace ESolution\Botpress\Tests\Feature;

use ElgiborSolution\Support\Exceptions\LegacyConfigException;
use ESolution\Botpress\BotpressServiceProvider;
use ESolution\Botpress\Tests\BotpressTestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

/** 3.0 breaks: removed keys fail loudly, routes config shape, install command. */
class UpgradeTest extends BotpressTestCase
{
    /** @param  string  $command  artisan command in argv (LegacyConfig only warns in maintenance commands) */
    private function bootProviderAgain(bool $console, string $command = 'package:discover'): void
    {
        $property = new \ReflectionProperty($this->app, 'isRunningInConsole');
        $before = [$property->getValue($this->app), $_SERVER['argv'] ?? null];
        $property->setValue($this->app, $console);
        $_SERVER['argv'] = ['artisan', $command];
        try {
            (new BotpressServiceProvider($this->app))->boot();
        } finally {
            $property->setValue($this->app, $before[0]);
            $_SERVER['argv'] = $before[1];
        }
    }

    private function uris(): array
    {
        Route::getRoutes()->refreshNameLookups();

        return collect(Route::getRoutes()->getRoutes())->map->uri()->all();
    }

    public function test_default_route_is_unchanged(): void
    {
        $route = collect(Route::getRoutes()->getRoutes())->first(fn ($r) => $r->uri() === 'botpress/{any}');

        $this->assertNotNull($route);
        $this->assertSame(['api', 'auth:api'], $route->gatherMiddleware());
        $this->assertNull($route->getName());
    }

    public function test_untouched_old_values_are_inert(): void
    {
        config(['botpress.route_prefix' => 'botpress', 'botpress.route_middleware' => ['api', 'auth:api']]);

        $this->bootProviderAgain(console: false);
        $this->addToAssertionCount(1);
    }

    public function test_untouched_published_2x_config_with_env_prefix_is_inert(): void
    {
        // A 2.x published file has 'route_prefix' => env('BOTPRESS_ROUTE_PREFIX', 'botpress'); the 3.0 routes.prefix reads the same env.
        config(['botpress.route_prefix' => 'support', 'botpress.route_middleware' => ['api', 'auth:api'], 'botpress.routes.prefix' => 'support']);

        $this->bootProviderAgain(console: false);
        $this->assertContains('support/{any}', $this->uris());
    }

    public function test_customized_removed_keys_fail_except_in_maintenance_commands(): void
    {
        config(['botpress.route_prefix' => 'bot', 'botpress.route_middleware' => ['api', 'auth:sanctum']]);

        try {
            $this->bootProviderAgain(console: false);
            $this->fail('expected LegacyConfigException');
        } catch (LegacyConfigException $e) {
            $this->assertStringContainsString('botpress.route_prefix: moved to routes.prefix', $e->getMessage());
            $this->assertStringContainsString('botpress.route_middleware: moved to routes.middleware', $e->getMessage());
        }

        foreach (['route:cache', 'config:cache', 'queue:work'] as $command) {
            try {
                $this->bootProviderAgain(console: true, command: $command);
                $this->fail("expected LegacyConfigException in {$command}");
            } catch (LegacyConfigException) {
            }
        }

        Log::spy();
        $this->bootProviderAgain(console: true, command: 'package:discover');
        $this->bootProviderAgain(console: true, command: 'botpress:install');
        Log::shouldHaveReceived('warning')->twice();
    }

    public function test_routes_block_without_prefix_fails_route_cache_and_registers_nothing_in_maintenance_commands(): void
    {
        config(['botpress.routes' => ['middleware' => ['api']]]);

        try {
            $this->bootProviderAgain(console: true, command: 'route:cache');
            $this->fail('expected LegacyConfigException');
        } catch (LegacyConfigException) {
        }

        Log::spy();
        $before = count(Route::getRoutes());
        $this->bootProviderAgain(console: true);
        $this->assertSame($before, count(Route::getRoutes()));
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_prefix_and_disabling_come_from_config(): void
    {
        config(['botpress.routes.prefix' => '/support/bot/']);
        $this->bootProviderAgain(console: true);
        $this->assertContains('support/bot/{any}', $this->uris());

        config(['botpress.routes' => ['enabled' => false]]);
        $before = count(Route::getRoutes());
        $this->bootProviderAgain(console: false);
        $this->assertSame($before, count(Route::getRoutes()));
    }

    public function test_install_is_idempotent_and_force_overwrites(): void
    {
        $target = config_path('botpress.php');
        $migrations = fn () => glob(database_path('migrations/*_create_botpress_*_table.php')) ?: [];
        File::delete([$target, ...$migrations()]);

        try {
            $this->artisan('botpress:install')
                ->expectsOutputToContain('Botpress.Conversations.Send')
                ->expectsOutputToContain('BOTPRESS_SERVER_URL')
                ->assertSuccessful();
            $this->assertFileExists($target);
            $this->assertCount(2, $migrations());

            file_put_contents($target, "<?php return ['edited' => true];\n");
            $this->artisan('botpress:install')->assertSuccessful();
            $this->assertStringContainsString('edited', (string) file_get_contents($target));
            $this->assertCount(2, $migrations(), 'no duplicate migrations');

            $this->artisan('botpress:install', ['--force' => true])->assertSuccessful();
            $this->assertStringNotContainsString('edited', (string) file_get_contents($target));
            $this->assertCount(2, $migrations());
        } finally {
            File::delete([$target, ...$migrations()]);
        }
    }

    public function test_only_this_packages_install_command_warns(): void
    {
        config(['botpress.route_prefix' => 'bot']);

        foreach (['passport:install', 'chatwoot:install', 'migrate'] as $command) {
            try {
                $this->bootProviderAgain(console: true, command: $command);
                $this->fail("expected LegacyConfigException in {$command}");
            } catch (LegacyConfigException) {
            }
        }

        Log::spy();
        $this->bootProviderAgain(console: true, command: 'botpress:install');
        Log::shouldHaveReceived('warning')->once();
    }
}
