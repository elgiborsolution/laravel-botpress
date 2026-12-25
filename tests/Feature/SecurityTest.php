<?php

namespace ESolution\Botpress\Tests\Feature;

use ESolution\Botpress\Tests\BotpressTestCase;
use Illuminate\Support\Facades\Http;

class SecurityTest extends BotpressTestCase
{
    private const PATH = '/botpress/api/v1/bots/my-bot/converse/user-1';

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response(['ok' => true], 200)]);
    }

    public function test_guest_is_rejected(): void
    {
        $this->postJson(self::PATH, ['type' => 'text'])->assertUnauthorized();
        Http::assertNothingSent();
    }

    public function test_user_without_send_permission_cannot_post(): void
    {
        $this->actingAsUserWith(['Botpress.Conversations.View'])
            ->postJson(self::PATH, ['type' => 'text'])
            ->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_user_without_view_permission_cannot_get(): void
    {
        $this->actingAsUserWith(['Botpress.Conversations.Send'])
            ->getJson(self::PATH)
            ->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_non_allow_listed_path_is_not_forwarded(): void
    {
        $this->actingAsUserWith()
            ->getJson('/botpress/api/v1/admin/users')
            ->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_dot_segments_are_rejected(): void
    {
        $this->actingAsUserWith()
            ->getJson('/botpress/api/v1/bots/my-bot/converse/..%2F..%2F..%2Fadmin%2Fusers')
            ->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_caller_cookies_are_not_forwarded(): void
    {
        $this->actingAsUserWith()
            ->withHeaders(['Cookie' => 'laravel_session=secret'])
            ->getJson(self::PATH)
            ->assertOk();

        Http::assertSent(fn ($request) => ! $request->hasHeader('cookie'));
    }

    public function test_outbound_request_has_timeouts(): void
    {
        config(['botpress.timeout' => 7, 'botpress.connect_timeout' => 3]);
        $seen = null;
        Http::fake(function ($request, array $options) use (&$seen) {
            $seen = $options;

            return Http::response(['ok' => true]);
        });

        $this->actingAsUserWith()->getJson(self::PATH)->assertOk();

        $this->assertSame(7, $seen['timeout']);
        $this->assertSame(3, $seen['connect_timeout']);
    }
}
