# elgibor-solution/laravel-botpress

Authenticated, permission-guarded bridge from a Laravel app to the Botpress v12 (Community Edition) HTTP API, scoped so each app user only acts as their own Botpress user.

## Install

```bash
composer require elgibor-solution/laravel-botpress
php artisan botpress:install   # publishes botpress-config + botpress-migrations (idempotent; --force overwrites)
php artisan migrate
```

- Migrations are **publish-only** `.stub` files (no `loadMigrationsFrom`). Publishing writes two files with fixed names:
  `2025_01_01_000000_create_botpress_configs_table.php` (only used with `use_database_config`) and
  `2025_01_01_000001_create_botpress_conversations_table.php` (always required: conversation ownership map).
  Re-publishing skips files that exist. Both are rerun-safe: `up()` is a no-op when the table exists, and `down()`
  leaves the table alone while an older timestamped copy (published by <= 2.1.0) is still recorded as ran.
- Env: `BOTPRESS_SERVER_URL`, `BOTPRESS_AUTH_TYPE` (`basic` default | `bearer` | `jwt` | `none`) plus that type's
  credentials (`BOTPRESS_AUTH_USERNAME`/`BOTPRESS_AUTH_PASSWORD`, `BOTPRESS_API_TOKEN`, or `BOTPRESS_AUTH_SECRET`/`BOTPRESS_JWT_EXPIRY`).
- Provider `ESolution\Botpress\BotpressServiceProvider` is auto-discovered; routes are loaded from `routes/api.php`.
  Requires PHP ^8.3, Laravel 12/13 and `elgibor-solution/laravel-support` ^1.0 (its provider is auto-discovered too).

## Public API

- `ESolution\Botpress\BotpressService` (singleton):
  - `forwardRequest(string $method, string $path, array $data = [], array $headers = [], array $query = []): Illuminate\Http\Client\Response`
    sends to `{server_url}/{path}` with the configured Botpress auth and timeouts; query on every method, JSON body
    except GET/HEAD. No path, permission or user-id checks (those are in the controller).
  - `getServerUrl(): string`, `getApiToken(): ?string` (database row wins when `use_database_config` is on).
- `ESolution\Botpress\Models\BotpressConfig` (table `botpress.table_name`, `value` with `encrypted` cast).
- `ESolution\Botpress\Support\ConversationOwners`: `owns(string $botId, string $conversationId, string $userId): bool`,
  `record(...)` (first owner wins, `insertOrIgnore`).
- `ESolution\Botpress\Auth\AuthStrategyInterface` + `BearerTokenStrategy`, `JwtStrategy` (HS256, `iat`/`exp`),
  `BasicAuthStrategy`, `NoAuthStrategy`. An unknown `auth_type` falls back to bearer.
- Artisan: `botpress:install [--force]` (publishes config + migrations, prints next steps); `botpress:encrypt-config` encrypts plaintext rows in the config table (idempotent, in a transaction).

Routes (one catch-all `Route::any('{any}')` registered with `PackageRoutes::api('botpress', ...)`, prefix
`botpress.routes.prefix`, middleware `botpress.routes.middleware`; OpenAPI 3.1 spec in `docs/openapi.json`):

| Method | Path | Ability (config key) | Purpose |
|---|---|---|---|
| GET, HEAD | `/{prefix}/{path}` | `Botpress.Conversations.View` (`permissions.view`) | Read (e.g. list conversations/messages) |
| any other | `/{prefix}/{path}` | `Botpress.Conversations.Send` (`permissions.send`) | Converse, send, create conversation |

Request pipeline (`BotpressBridgeController::handle`), in order:
1. `Gate::authorize` the ability (skipped when null).
2. Path must match `allowed_paths` (per segment: `*` = one, trailing `**` = rest); segments only
   `A-Za-z0-9_-.~@:+=,`, no `.`/`..`; encoded `/ \ ? # % .` or NUL in the raw URI → 404.
3. Botpress user id = `user_id_resolver($user)` or `user_id_prefix . auth id` (sha256-shortened to 40 chars when
   too long or non `[A-Za-z0-9_-]`). It replaces the user id segment after `converse/`, `mod/channel-web/messages/`,
   `mod/channel-web/conversations/` and body/query `userId`, `webUserId`, `user_id`.
4. Conversation ids (path segment after the user under `conversations/`, or `conversationId`/`convoId` in body or query)
   must be in the owner table for that bot + user → else 403.
5. Forward; caller `Host`, `Authorization`, `Cookie`, `X-XSRF-TOKEN`, `X-CSRF-TOKEN`, `Content-Length` are dropped.
   Successful channel-web `conversations` responses record returned ids (`convoId`, `conversations[].id`) as owned.

Responses: Botpress responses are passed through unchanged in both envelope modes. The package's own errors
(401/403/404/500) are Laravel's default bodies when `ELGIBOR_RESPONSE_ENVELOPE` is off (default, byte-identical to
2.x, golden test `tests/Feature/LegacyResponsesTest.php`) and laravel-support's envelope when on (rendered by
laravel-support because the route is an `api()` route; the controller has no envelope code).

## Config (`config/botpress.php`)

| Key | Meaning |
|---|---|
| `server_url` | Botpress server root (`BOTPRESS_SERVER_URL`, default `http://localhost:3000`). |
| `api_token` | Token for `bearer` auth. |
| `routes.enabled` | `false` registers no route (default `true`). |
| `routes.prefix` | Route prefix (`BOTPRESS_ROUTE_PREFIX`, default `botpress`); required while enabled. |
| `routes.middleware` | Default `['api', 'auth:api']`. |
| `permissions` | `view` / `send` → ability; `null` skips the check. |
| `allowed_paths` | Forwardable path patterns; default converse + channel-web messages/conversations. |
| `user_id_prefix` | Prefix for derived Botpress user ids (default `laravel-`, max 20 chars `[A-Za-z0-9_-]`). |
| `user_id_resolver` | Invokable class name `__invoke($user): string` (must return <= 40 chars). |
| `conversations_table` | Ownership map table (default `botpress_conversations`). |
| `timeout`, `connect_timeout` | Outbound timeouts in seconds (30 / 10). |
| `use_database_config` | Read `server_url`, `api_token`, `auth_type`, `auth_secret`, `jwt_expiry`, `auth_username`, `auth_password` from the config table. |
| `table_name` | Config table (default `botpress_configs`). |
| `auth_type` | `basic` (default), `bearer`, `jwt`, `none`. |
| `auth_secret`, `jwt_expiry` | JWT signing secret and lifetime (seconds). |
| `auth_username`, `auth_password` | Basic auth credentials. |

Removed in 3.0 (`LegacyConfig::assertAbsent()` in `boot()`; customized values throw `LegacyConfigException`):
`route_prefix`, `route_middleware`.

## Permissions

`Botpress.Conversations.View`, `Botpress.Conversations.Send` (from `config('botpress.permissions')`).
`php artisan authentication:sync-permissions Botpress.Conversations.View Botpress.Conversations.Send`; apps without
laravel-authentication define Gates with these names.

## Events

None. No events are fired and there is no Botpress webhook/callback endpoint.

## Testing in apps

No fake yet; use `Http::fake` for your Botpress host. Run the published migrations (the bridge queries the
conversations table), grant the abilities, and act as an `api` user:

```php
Http::fake(['http://localhost:3000/api/v1/bots/my-bot/converse/laravel-1' => Http::response(['responses' => []], 200)]);
Gate::before(fn ($u, $ability) => str_starts_with($ability, 'Botpress.') ? true : null);
$this->actingAs($user /* id 1 */, 'api')
    ->postJson('/botpress/api/v1/bots/my-bot/converse/anything', ['type' => 'text', 'text' => 'hi'])
    ->assertOk(); // forwarded as converse/laravel-1
```

With `use_database_config`, set `app.key` (values are encrypted). See `tests/BotpressTestCase.php`.

## Invariants (do not break)

- The bridge uses the server's Botpress credentials: keep it authenticated + permission-checked by default.
- The Botpress user id always comes from the authenticated user; caller-supplied user ids in path, body or query
  are overwritten. Never let a request name another user's conversation (owner map check before forwarding;
  first owner wins, never reassigned).
- `allowed_paths` matching is per segment on the validated path; the checked path is the forwarded path. Do not
  switch to `Str::is` or substring matching.
- Never forward the caller's `Authorization`, `Cookie` or CSRF headers. Outbound calls have timeouts and are not retried.
- Config table values are encrypted (`encrypted` cast); plaintext rows make the service throw until
  `botpress:encrypt-config` is run.
- Both envelope modes: off = byte-identical legacy responses; upstream responses are never enveloped.
- Permissions are 3-segment `Module.Resource.Action`.
- Released migrations/stubs are immutable: schema changes go in a new stub, published under a fixed file name,
  with `Schema::hasTable`/`hasColumn` guards so it is safe to re-run.

## Working on this repo

- `composer install`, then `composer test` (PHPUnit + Orchestra Testbench),
  `composer validate --strict`, `composer audit`.
- `composer openapi` regenerates `docs/openapi.json` (dedoc/scramble via Testbench, `tools/openapi.php`); `composer openapi:check` fails if it is stale (CI, PHP 8.4/Laravel 13 cell). Rerun after changing routes, controllers, validation rules or models.
- `composer analyse`: PHPStan level 5 with `phpstan-baseline.neon` (empty; fix new findings instead of baselining).
- Tests: `tests/Feature` (bridge, path strictness, security, user scope, `LegacyResponsesTest` golden 2.1.1 responses
  in both envelope modes (re-record only with `RECORD_LEGACY=1`), `UpgradeTest` LegacyConfig/routes/install),
  `tests/Unit` (config, encrypted config); base class `tests/BotpressTestCase.php`.
- CI (`.github/workflows/ci.yml`): PHP 8.3/8.4 × Laravel 12/13; validate, audit, test; the 8.4/13 cell also runs
  the OpenAPI drift check, `composer analyse` and `vendor/bin/esol-lint readme README.md`.
- Versioning: SemVer, tags without prefix (`2.0.0`). CHANGELOG.md entry for every change; breaking → next major +
  a section in UPGRADE.md (README "Upgrading" links to it).
