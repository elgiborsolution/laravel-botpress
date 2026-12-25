<?php

namespace ESolution\Botpress\Tests\Feature;

use ESolution\Botpress\Tests\BotpressTestCase;
use Illuminate\Support\Facades\Http;

class UserScopeTest extends BotpressTestCase
{
    private const CW = '/botpress/api/v1/bots/bot1/mod/channel-web';

    public function test_path_user_id_is_replaced_by_authenticated_user(): void
    {
        Http::fake(['*' => Http::response(['ok' => true])]);

        $this->actingAsUserWith()
            ->postJson('/botpress/api/v1/bots/bot1/converse/someone-else', ['type' => 'text', 'userId' => 'someone-else'])
            ->assertOk();

        Http::assertSent(fn ($r) => $r->url() === 'http://localhost:3000/api/v1/bots/bot1/converse/laravel-1'
            && $r['userId'] === 'laravel-1');
    }

    public function test_custom_resolver_is_used(): void
    {
        Http::fake(['*' => Http::response(['ok' => true])]);
        config(['botpress.user_id_resolver' => FakeResolver::class]);

        $this->actingAsUserWith()->postJson('/botpress/api/v1/bots/bot1/converse/x', ['type' => 'text'])->assertOk();

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/converse/custom-1'));
    }

    public function test_unknown_conversation_is_rejected(): void
    {
        Http::fake(['*' => Http::response(['ok' => true])]);

        $this->actingAsUserWith()->postJson(self::CW . '/conversations/laravel-1/42/get')->assertForbidden();
        $this->actingAsUserWith()->postJson(self::CW . '/messages/laravel-1', ['conversationId' => 42, 'text' => 'hi'])->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_conversation_returned_to_user_is_usable_by_that_user_only(): void
    {
        Http::fake([
            '*/conversations/laravel-1/new' => Http::response(['convoId' => 42]),
            '*/conversations/laravel-1/list' => Http::response(['conversations' => [['id' => 7]]]),
            '*' => Http::response(['ok' => true]),
        ]);

        $this->actingAsUserWith()->postJson(self::CW . '/conversations/x/new')->assertOk();
        $this->actingAsUserWith()->postJson(self::CW . '/conversations/x/list')->assertOk();
        $this->actingAsUserWith()->postJson(self::CW . '/conversations/x/42/get')->assertOk();
        $this->actingAsUserWith()->postJson(self::CW . '/messages/x', ['conversationId' => 7, 'text' => 'hi'])->assertOk();

        // Another user cannot touch conversation 42, even naming user 1 in the path.
        $this->actingAs((new \Illuminate\Foundation\Auth\User())->forceFill(['id' => 2]), 'api')
            ->postJson(self::CW . '/conversations/laravel-1/42/get')
            ->assertForbidden();
    }
}

class FakeResolver
{
    public function __invoke($user): string
    {
        return 'custom-' . $user->getAuthIdentifier();
    }
}
