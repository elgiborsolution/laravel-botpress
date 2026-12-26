<?php

namespace ESolution\Botpress\Tests;

use ElgiborSolution\Support\SupportServiceProvider;
use ESolution\Botpress\BotpressServiceProvider;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Gate;
use Orchestra\Testbench\TestCase;

class BotpressTestCase extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [
            SupportServiceProvider::class,
            BotpressServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app)
    {
        $app['config']->set('app.key', 'base64:' . base64_encode(str_repeat('k', 32)));
        $app['config']->set('auth.guards.api', ['driver' => 'session', 'provider' => 'users']);
    }

    protected function defineDatabaseMigrations()
    {
        (require __DIR__ . '/../database/migrations/create_botpress_configs_table.php.stub')->up();
        (require __DIR__ . '/../database/migrations/create_botpress_conversations_table.php.stub')->up();
    }

    /**
     * Act as an API user holding the given abilities.
     */
    protected function actingAsUserWith(array $abilities = ['Botpress.Conversations.View', 'Botpress.Conversations.Send']): static
    {
        Gate::before(fn ($user, string $ability) => in_array($ability, $abilities, true) ? true : null);

        return $this->actingAs((new User())->forceFill(['id' => 1]), 'api');
    }
}
