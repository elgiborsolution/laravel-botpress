<?php

namespace ESolution\Botpress\Tests\Feature;

use ESolution\Botpress\Tests\BotpressTestCase;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

/**
 * Golden responses of the bridge, recorded from 2.1.1 (before the envelope existed).
 * Envelope off: byte-identical (status + raw body). Envelope on: upstream responses still pass through
 * unchanged; only the package's own errors become the envelope.
 * Re-record only on purpose: RECORD_LEGACY=1 vendor/bin/phpunit --filter LegacyResponsesTest
 */
class LegacyResponsesTest extends BotpressTestCase
{
    public const FIXTURE = __DIR__.'/../Fixtures/legacy/responses.json';

    /** Cases answered by Botpress itself (passthrough in both modes). */
    private const UPSTREAM = ['upstream_converse_200', 'upstream_new_conversation_200', 'upstream_400', 'upstream_text_200'];

    public function test_off_mode_answers_byte_identically_to_the_legacy_release(): void
    {
        $actual = $this->scenario();

        if (env('RECORD_LEGACY')) {
            $this->assertEmpty(env('CI'), 'RECORD_LEGACY must not be set in CI');
            @mkdir(dirname(self::FIXTURE), 0777, true);
            file_put_contents(self::FIXTURE, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
            $this->markTestIncomplete('Recorded '.self::FIXTURE.'; review the diff, then rerun without RECORD_LEGACY.');
        }

        $expected = json_decode((string) file_get_contents(self::FIXTURE), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(array_keys($expected), array_keys($actual), 'same cases');
        foreach ($expected as $case => $response) {
            $this->assertSame($response, $actual[$case], "legacy response changed: {$case}");
        }
    }

    public function test_on_mode_envelopes_package_errors_and_passes_upstream_through(): void
    {
        config(['elgibor.responses.envelope' => true]);
        $legacy = json_decode((string) file_get_contents(self::FIXTURE), true, flags: JSON_THROW_ON_ERROR);

        foreach ($this->scenario() as $case => $response) {
            if (in_array($case, self::UPSTREAM, true)) {
                $this->assertSame($legacy[$case], $response, "upstream passthrough: {$case}");

                continue;
            }
            $this->assertSame($legacy[$case]['status'], $response['status'], "status unchanged: {$case}");
            $this->assertSame(self::envelopeOf($legacy[$case]), json_decode($response['body'], true), "envelope: {$case}");
        }
    }

    /** Mechanical rule (design 3.3) for an error: message = old message, else reason phrase; 404 -> "Not found."; 5xx hidden. */
    private static function envelopeOf(array $legacy): array
    {
        $status = $legacy['status'];
        $old = (string) (json_decode($legacy['body'], true)['message'] ?? '');
        $message = match (true) {
            $status === 404 && $old === '' => 'Not found.',
            $status >= 500 => 'Server error.',
            default => $old !== '' ? $old : Response::$statusTexts[$status],
        };

        return ['status' => $status, 'message' => $message, 'data' => null, 'errors' => null];
    }

    /** @return array<string, array{status: int, body: string}> */
    protected function scenario(): array
    {
        config(['app.debug' => false, 'botpress.auth_type' => 'none']);
        $granted = ['Botpress.Conversations.View', 'Botpress.Conversations.Send'];
        Gate::before(function ($user, string $ability) use (&$granted) {
            return in_array($ability, $granted, true) ? true : null;
        });
        $cw = 'http://localhost:3000/api/v1/bots/bot1/mod/channel-web';
        Http::fake([
            'http://localhost:3000/api/v1/bots/bot1/converse/laravel-1' => Http::response(['responses' => [['type' => 'text', 'text' => 'Hi']]], 200),
            "{$cw}/conversations/laravel-1/new" => Http::response(['convoId' => 'c-1'], 200),
            "{$cw}/messages/laravel-1" => Http::response(['message' => 'Invalid payload'], 400),
            "{$cw}/conversations/laravel-1/list*" => Http::response('plain text', 200, ['Content-Type' => 'text/plain']),
            'http://localhost:3000/api/v1/bots/down/converse/laravel-1' => fn () => throw new ConnectionException('cURL error 7: refused'),
        ]);

        $out = [];
        $rec = function (string $case, $r) use (&$out) {
            $out[$case] = ['status' => $r->getStatusCode(), 'body' => (string) $r->getContent()];
        };
        $cwPath = '/botpress/api/v1/bots/bot1/mod/channel-web';

        $rec('unauthenticated_401', $this->postJson('/botpress/api/v1/bots/bot1/converse/x', ['type' => 'text']));
        $this->actingAs((new User())->forceFill(['id' => 1]), 'api');
        $rec('upstream_converse_200', $this->postJson('/botpress/api/v1/bots/bot1/converse/x', ['type' => 'text', 'text' => 'hello']));
        $rec('upstream_new_conversation_200', $this->postJson("{$cwPath}/conversations/x/new"));
        $rec('upstream_400', $this->postJson("{$cwPath}/messages/x", ['payload' => []]));
        $rec('upstream_text_200', $this->getJson("{$cwPath}/conversations/x/list"));
        $rec('conversation_not_owned_403', $this->getJson("{$cwPath}/conversations/x/c-999"));
        $rec('path_not_allowed_404', $this->getJson('/botpress/api/v1/admin/users'));
        $rec('upstream_down_500', $this->postJson('/botpress/api/v1/bots/down/converse/x', ['type' => 'text']));
        config(['botpress.user_id_prefix' => str_repeat('p', 21)]);
        $rec('invalid_prefix_500', $this->postJson('/botpress/api/v1/bots/bot1/converse/x', ['type' => 'text']));
        $granted = ['Botpress.Conversations.View'];
        $rec('permission_403', $this->postJson('/botpress/api/v1/bots/bot1/converse/x', ['type' => 'text']));

        return $out;
    }
}
