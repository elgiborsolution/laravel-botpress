<?php

namespace ESolution\Botpress\Tests\Feature;

use ESolution\Botpress\Tests\BotpressTestCase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

class PathStrictnessTest extends BotpressTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response(['ok' => true])]);
    }

    public static function smuggledPaths(): array
    {
        return [
            'encoded fragment + slashes' => ['api/v1/bots/b%2Fadmin%2Fusers%23/converse/y'],
            'encoded dot segments' => ['api/v1/bots/..%2F..%2Fadmin%23/converse/y'],
            'encoded query' => ['api/v1/bots/b%3Fx=1/converse/y'],
            'backslash' => ['api/v1/bots/b%5C..%5Cadmin/converse/y'],
            'double encoded' => ['api/v1/bots/b%252Fadmin/converse/y'],
            'extra segments in single wildcard' => ['api/v1/bots/b/admin/x/converse/y'],
            'empty segment' => ['api/v1/bots//converse/y'],
            'single dot' => ['api/v1/bots/./converse/y'],
        ];
    }

    #[DataProvider('smuggledPaths')]
    public function test_smuggled_paths_are_rejected(string $path): void
    {
        $this->actingAsUserWith()->postJson('/botpress/' . $path, ['type' => 'text'])->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_legitimate_nested_channel_web_path_is_allowed(): void
    {
        $this->actingAsUserWith()->postJson('/botpress/api/v1/bots/b/converse/x/secured', ['type' => 'text'])->assertOk();

        Http::assertSent(fn ($r) => $r->url() === 'http://localhost:3000/api/v1/bots/b/converse/laravel-1/secured');
    }

    public function test_query_user_id_is_overridden_and_query_conversation_checked(): void
    {
        $this->actingAsUserWith()->getJson('/botpress/api/v1/bots/b/converse/x?userId=victim')->assertOk();
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/converse/laravel-1?userId=laravel-1'));

        $this->actingAsUserWith()
            ->getJson('/botpress/api/v1/bots/b/mod/channel-web/conversations/x/list?conversationId=99')
            ->assertForbidden();
    }
}
