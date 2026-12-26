# Laravel Botpress Bridge

A Laravel package that acts as an authenticated bridge to the Botpress v12 Community Edition API.

## Features

- Bridge allow-listed Botpress API endpoints with a configurable prefix, behind auth + permissions.
- Mirror same API path, payload, and response as Botpress.
- Handle configuration from `.env` or Database.
- Production ready with comprehensive tests.

## Installation

```bash
composer require elgibor-solution/laravel-botpress
php artisan botpress:install   # publishes botpress-config + botpress-migrations (--force overwrites)
php artisan migrate
```

Requires PHP 8.3+, Laravel 12 or 13 and `elgibor-solution/laravel-support` ^1.0 (installed as a dependency).
The service provider is auto-discovered. The migrations are **not** auto-loaded; publishing copies two stubs
under fixed file names:

| Tag | Publishes |
|-----|-----------|
| `botpress-config` | `config/botpress.php` |
| `botpress-migrations` | `2025_01_01_000000_create_botpress_configs_table.php` (only used with `BOTPRESS_USE_DATABASE_CONFIG`) and `2025_01_01_000001_create_botpress_conversations_table.php` (required: conversation ownership map) |

Publishing again skips files that already exist, and both migrations are no-ops when their table exists, so
re-publishing after an upgrade is safe. Then create the permissions
(see [Permissions](#permissions)).

## Configuration

Publish the config file:

```bash
php artisan vendor:publish --tag="botpress-config"
```

### Environment Variables

The package supports both **Botpress Cloud** and **Botpress Community Edition (CE)** with different authentication methods.

#### For Botpress Cloud

```env
BOTPRESS_SERVER_URL=https://your-cloud-instance.botpress.cloud
BOTPRESS_AUTH_TYPE=bearer
BOTPRESS_API_TOKEN=bp_pat_your_token_here
BOTPRESS_ROUTE_PREFIX=botpress
BOTPRESS_USE_DATABASE_CONFIG=false
```

#### For Botpress CE (No Authentication)

Ideal for development or internal networks:

```env
BOTPRESS_SERVER_URL=http://localhost:3000
BOTPRESS_AUTH_TYPE=none
BOTPRESS_ROUTE_PREFIX=botpress
BOTPRESS_USE_DATABASE_CONFIG=false
```

#### For Botpress CE (JWT Authentication)

When your CE instance requires JWT tokens:

```env
BOTPRESS_SERVER_URL=http://your-botpress-server:3000
BOTPRESS_AUTH_TYPE=jwt
BOTPRESS_AUTH_SECRET=your-jwt-secret-key
BOTPRESS_JWT_EXPIRY=3600
BOTPRESS_ROUTE_PREFIX=botpress
BOTPRESS_USE_DATABASE_CONFIG=false
```

#### For Botpress CE (Basic Authentication)

When your CE instance uses basic auth:

```env
BOTPRESS_SERVER_URL=http://your-botpress-server:3000
BOTPRESS_AUTH_TYPE=basic
BOTPRESS_AUTH_USERNAME=admin
BOTPRESS_AUTH_PASSWORD=your-password
BOTPRESS_ROUTE_PREFIX=botpress
BOTPRESS_USE_DATABASE_CONFIG=false
```

### Authentication Types

- **`bearer`** - For Botpress Cloud (uses PAT/BAK/IAK tokens)
- **`jwt`** - For Botpress CE with JWT authentication
- **`basic`** - For Botpress CE with HTTP Basic authentication
- **`none`** - For Botpress CE without authentication (development/internal)

### Config reference

| Key | Env | Default | Meaning |
|---|---|---|---|
| `server_url` | `BOTPRESS_SERVER_URL` | `http://localhost:3000` | Botpress server root |
| `api_token` | `BOTPRESS_API_TOKEN` | `null` | Token for `bearer` auth |
| `routes.enabled` | | `true` | `false` registers no route |
| `routes.prefix` | `BOTPRESS_ROUTE_PREFIX` | `botpress` | Bridge route prefix (required while enabled; `''` allowed) |
| `routes.middleware` | | `['api', 'auth:api']` | Bridge route middleware |
| `permissions.view` / `permissions.send` | | `Botpress.Conversations.View` / `Botpress.Conversations.Send` | Abilities; `null` skips the check |
| `allowed_paths` | | converse + channel-web (see below) | Forwardable path patterns |
| `user_id_prefix` | `BOTPRESS_USER_ID_PREFIX` | `laravel-` | Prefix of derived Botpress user ids |
| `user_id_resolver` | | `null` | Invokable class `__invoke($user): string` |
| `conversations_table` | `BOTPRESS_CONVERSATIONS_TABLE` | `botpress_conversations` | Conversation ownership table |
| `timeout` / `connect_timeout` | `BOTPRESS_TIMEOUT` / `BOTPRESS_CONNECT_TIMEOUT` | `30` / `10` | Outbound timeouts (seconds) |
| `use_database_config` | `BOTPRESS_USE_DATABASE_CONFIG` | `false` | Read settings from the config table |
| `table_name` | `BOTPRESS_CONFIG_TABLE` | `botpress_configs` | Config table |
| `auth_type` | `BOTPRESS_AUTH_TYPE` | `basic` | `basic`, `bearer`, `jwt`, `none` (unknown values use bearer) |
| `auth_secret` / `jwt_expiry` | `BOTPRESS_AUTH_SECRET` / `BOTPRESS_JWT_EXPIRY` | `null` / `3600` | JWT (HS256) secret and lifetime |
| `auth_username` / `auth_password` | `BOTPRESS_AUTH_USERNAME` / `BOTPRESS_AUTH_PASSWORD` | `null` | Basic auth credentials |

### Database Configuration

If you want to manage configuration via database, publish and run the migrations (see Installation), then set `BOTPRESS_USE_DATABASE_CONFIG=true` in your `.env`. Write values through the
`ESolution\Botpress\Models\BotpressConfig` model (`BotpressConfig::updateOrCreate(['key' => 'api_token'], ['value' => '...'])`)
so they are encrypted. The package will look for configuration keys in the `botpress_configs` table:

**Available keys:**
- `server_url` - Botpress server URL
- `api_token` - API token (for bearer auth)
- `auth_type` - Authentication type (bearer, jwt, basic, none)
- `auth_secret` - JWT secret key (for JWT auth)
- `jwt_expiry` - JWT expiration in seconds (for JWT auth)
- `auth_username` - Username (for basic auth)
- `auth_password` - Password (for basic auth)

## Routes

Machine-readable spec: [`docs/openapi.json`](docs/openapi.json) (OpenAPI 3.1, generated by `composer openapi`; each operation lists its required permission in `x-permission`). Paths use the default prefix; the catch-all route is listed once per method (GET, POST, PUT, PATCH, DELETE; HEAD and OPTIONS omitted).

| Route | Method | Permission (config key) |
|---|---|---|
| `{prefix}/{path}` | GET, HEAD | `Botpress.Conversations.View` (`botpress.permissions.view`) |
| `{prefix}/{path}` | POST, PUT, PATCH, DELETE, ... | `Botpress.Conversations.Send` (`botpress.permissions.send`) |

- Middleware: `botpress.routes.middleware`, default `['api', 'auth:api']`.
- `{path}` must match one of `botpress.allowed_paths`. Patterns match per segment: `*` is exactly one
  segment, a trailing `**` is zero or more segments. Default:
  `api/v1/bots/*/converse/*/**`, `api/v1/bots/*/mod/channel-web/messages/*/**`,
  `api/v1/bots/*/mod/channel-web/conversations/*/**`. Anything else returns 404.
- Path segments may only contain `A-Z a-z 0-9 _ - . ~ @ : + = ,`; `.`/`..`/empty segments and encoded
  `/ \ ? # % .` in the request URI are rejected with 404.

### Responses (`ELGIBOR_RESPONSE_ENVELOPE`)

Botpress's responses are always passed through unchanged (status, body, headers), in both modes. The switch only
changes the package's own errors. Off (default): Laravel's default bodies, exactly as in 2.x
(`{"message": "Unauthenticated."}`, `{"message": "This action is unauthorized."}`, `{"message": ""}` for a path that
is not allow-listed or a conversation the user does not own). With `ELGIBOR_RESPONSE_ENVELOPE=true` (one switch for
all Elgibor packages in the app) they use laravel-support's envelope:

```json
{"status": 401, "message": "Unauthenticated.", "data": null, "errors": null}
{"status": 403, "message": "This action is unauthorized.", "data": null, "errors": null}
{"status": 403, "message": "Forbidden", "data": null, "errors": null}
{"status": 404, "message": "Not found.", "data": null, "errors": null}
{"status": 500, "message": "Server error.", "data": null, "errors": null}
```

### User identity and conversation ownership

- The Botpress user id is always derived from the authenticated user: `botpress.user_id_prefix`
  (default `laravel-`) + `auth()->id()`, or set `botpress.user_id_resolver` to an invokable class
  (`__invoke($user): string`). Botpress v12 rejects user ids over 40 characters, so when `prefix + id`
  is longer than 40 or the id has characters outside `A-Z a-z 0-9 _ -` (e.g. UUID keys), the default is
  `prefix` + the first `40 - strlen(prefix)` hex chars of `sha256(id)` (deterministic). The prefix must be
  at most 20 characters of `A-Z a-z 0-9 _ -`. A custom resolver must return at most 40 characters itself. The user id segment after `converse/`, `channel-web/messages/` and
  `channel-web/conversations/` and the body/query keys `userId`, `webUserId`, `user_id` are overwritten with it.
- Channel-web conversation ids (path segment after the user id under `conversations/`, or body or query
  `conversationId` / `convoId`) are only forwarded if Botpress previously returned that id to the
  same user (`POST conversations/{user}/new` → `{convoId}` or `GET conversations/{user}` →
  `{conversations: [{id}]}`, recorded in `botpress.conversations_table`).
  Otherwise the bridge answers 403. List conversations first to register existing ones.
- Supported Botpress API: the channel-web routes with the user id in the path, as shipped in Botpress
  v12.0–v12.18 (`messages/:userId`, `conversations/:userId`, `conversations/:userId/new`,
  `conversations/:userId/:conversationId[/...]`, conversation id in the path or `?conversationId=`; source:
  https://github.com/botpress/v12/blob/v12.18.0/modules/channel-web/src/backend/api.ts). From v12.19 channel-web
  identifies the user by a websocket `webSessionId` in the body instead
  (https://github.com/botpress/v12/blob/master/modules/channel-web/src/backend/api.ts); a server-side bridge
  cannot scope that, so those routes are not supported (they fail with 403/404, never reach another user).
  `converse/:userId[/secured]` is the core Converse API (same in all v12 releases).
- Botpress rejects user ids longer than 40 characters (`USER_ID_MAX_LENGTH`), so keep
  `user_id_prefix` + id (or your resolver's output) within 40 characters (e.g. UUID ids need a short prefix).
- Set a permission to `null` to skip that check (authentication still applies).

Other config: `botpress.timeout` (default 30s, `BOTPRESS_TIMEOUT`), `botpress.connect_timeout` (default 10s, `BOTPRESS_CONNECT_TIMEOUT`).

## Permissions

GET/HEAD requests need `Botpress.Conversations.View` (`botpress.permissions.view`), every other method
`Botpress.Conversations.Send` (`botpress.permissions.send`). Create the permissions (with elgibor-solution/laravel-authentication v2):

```bash
php artisan authentication:sync-permissions Botpress.Conversations.View Botpress.Conversations.Send
```

Apps without laravel-authentication must define Gates with those names.


## Security notes

- The bridge calls Botpress with the **server's** credentials. Keep `allowed_paths` as narrow as possible;
  `['**']` exposes Botpress admin endpoints to every user holding the permission.
- Users cannot act as another Botpress user or open another user's conversation (see above). Paths you add
  to `allowed_paths` outside the user-scoped prefixes only get the body user-id override.
- The caller's `Authorization`, `Cookie` and CSRF headers are never forwarded.
- With `use_database_config`, config values are encrypted with `APP_KEY` (`encrypted` cast). Rotating `APP_KEY`
  requires re-saving them.
- This package has no webhook endpoint.

## Usage

Simply make requests to your Laravel application using the configured prefix.

For example, if your prefix is `botpress`, a request to:
`POST https://your-laravel-app.com/botpress/api/v1/bots/my-bot/converse/my-user`

Will be bridged to:
`POST http://your-botpress-server:3000/api/v1/bots/my-bot/converse/my-user`

Headers (except `host`, `authorization`, `cookie`, CSRF headers) and payloads are forwarded as received; the query string is forwarded on every method.

## PHP API

`ESolution\Botpress\BotpressService` (container singleton) forwards a request with the configured server URL,
Botpress auth and timeouts. It does **no** path, permission or user-id checks, so validate input yourself:

```php
use ESolution\Botpress\BotpressService;

// forwardRequest(string $method, string $path, array $data = [], array $headers = [], array $query = []): Illuminate\Http\Client\Response
$response = app(BotpressService::class)->forwardRequest('POST', 'api/v1/bots/my-bot/converse/laravel-1', [
    'type' => 'text',
    'text' => 'hello',
]);

$replies = $response->json('responses');
```

Also available: `getServerUrl(): string`, `getApiToken(): ?string`, the `BotpressConfig` model, and
`ESolution\Botpress\Support\ConversationOwners` (`owns($botId, $conversationId, $userId)`, `record(...)`).

Artisan: `php artisan botpress:encrypt-config` encrypts plaintext values in the config table (already-encrypted rows
are skipped).

## Events

None. The package fires no events and has no Botpress webhook endpoint.

## Testing

### In your app

There is no fake. Use `Http::fake` for your Botpress host, run the package migrations in the test database (the
bridge reads the conversations table), grant the abilities, and act as an `api` user:

```php
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;

Http::fake([
    'http://localhost:3000/api/v1/bots/my-bot/converse/laravel-1' => Http::response(['responses' => []], 200),
]);
Gate::before(fn ($user, $ability) => str_starts_with($ability, 'Botpress.') ? true : null);

$this->actingAs($user, 'api') // $user->id === 1
    ->postJson('/botpress/api/v1/bots/my-bot/converse/someone-else', ['type' => 'text', 'text' => 'hi'])
    ->assertOk(); // forwarded as converse/laravel-1
```

With `use_database_config`, set an `app.key` (values are encrypted).

### This package

```bash
composer test
```

Tests use Orchestra Testbench and PHPUnit (`tests/Feature`, `tests/Unit`). CI runs PHP 8.3 and 8.4 against Laravel 12
and 13; PHPStan (level 5), the README lint and `composer openapi:check` run in the PHP 8.4 / Laravel 13 cell.

## Upgrading

3.0 moves the route onto `elgibor-solution/laravel-support`: `route_prefix` / `route_middleware` → `routes.prefix` /
`routes.middleware` (customized old keys fail loudly with `LegacyConfigException`), PHP 8.3+, an optional response
envelope for the package's own errors, and `php artisan botpress:install`. Step-by-step diffs for every major:
[UPGRADE.md](UPGRADE.md).

## License

Apache-2.0, see [LICENSE](LICENSE).
