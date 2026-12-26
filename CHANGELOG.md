# Changelog

All notable changes to this project are documented here. Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [3.0.0] - 2026-12-26

### Breaking
See [UPGRADE.md](UPGRADE.md#from-2x-to-30).
- Route config moved into `routes` (`enabled`, `prefix`, `middleware`); `route_prefix` and `route_middleware` removed.
  Customized old values throw `LegacyConfigException` (maintenance commands only warn). Default URL, middleware and
  route name unchanged; `BOTPRESS_ROUTE_PREFIX` unchanged.
- Requires PHP ^8.3 and `elgibor-solution/laravel-support` ^1.1.

### Added
- Optional response envelope (`ELGIBOR_RESPONSE_ENVELOPE=true`, laravel-support): the package's own errors use
  `{status, message, data, errors}`. Off by default (byte-identical to 2.1.1, golden tests); Botpress responses are
  passed through unchanged in both modes.
- `routes.enabled` (false registers no route).
- `php artisan botpress:install [--force]`.
- UPGRADE.md, PHPStan level 5 (`composer analyse`), README lint, Dependabot, CODEOWNERS; CI runs
  PHP 8.3/8.4 × Laravel 12/13.

## [2.1.1] - 2026-12-26

### Fixed
- `botpress-migrations` publishes under fixed file names (`2025_01_01_000000_create_botpress_configs_table.php`,
  `2025_01_01_000001_create_botpress_conversations_table.php`) instead of the current timestamp, so re-publishing no
  longer creates duplicate migrations that fail with "table already exists".
- Both migration stubs are rerun-safe: `up()` skips an existing table; `down()` keeps the table while an older
  timestamped copy is still recorded as ran. The configs stub is now an anonymous class (no class-name clash with an
  old `CreateBotpressConfigsTable` copy). Apps that already migrated need no action.

## [2.1.0] - 2026-12-26

### Added
- `docs/openapi.json`: OpenAPI 3.1 spec of the bridge route (required permission in `x-permission`), generated with
  dedoc/scramble (dev dependency, pinned `0.13.55`) by `tools/openapi.php`.
- `composer openapi` (regenerate) and `composer openapi:check` (fail on drift; runs in CI on PHP 8.4 / Laravel 13).
- PHPDoc and a `#[Dedoc\Scramble\Attributes\Response]` attribute on `BotpressBridgeController::handle` for the spec;
  attributes are inert at runtime (Scramble is not required in apps).

## [2.0.1] - 2026-12-26

### Added
- `AGENTS.md`, `CLAUDE.md` and `llms.txt`: concise package reference for developers and AI agents.

### Changed
- README: publish-tag table, config reference, PHP API (`BotpressService`, `ConversationOwners`,
  `botpress:encrypt-config`), events (none), and how to test app code with `Http::fake`.

## [2.0.0] - 2026-12-25

### Security
- Bridge route now requires authentication (`['api', 'auth:api']`, configurable via `botpress.route_middleware`).
- Bridge route authorizes every request: `Botpress.Conversations.View` (GET/HEAD) or `Botpress.Conversations.Send` (other methods); names configurable in `botpress.permissions`.
- Only allow-listed Botpress paths are forwarded (`botpress.allowed_paths`, default: converse + channel-web), matched strictly per segment (`*` = one segment, trailing `**` = rest). Dot/empty segments, unsafe characters and encoded `/ \ ? # % .` are rejected.
- The caller's `Cookie` and CSRF headers are no longer forwarded to Botpress.
- The Botpress user id is derived from the authenticated user (`user_id_prefix` + auth id, hashed to 40 chars when longer, or `user_id_resolver`); user ids in the path, body or query are overridden.
- Channel-web conversation ids are accepted only if Botpress returned them to the same user before (local owner map, `botpress_conversations` table); others get 403.
- Database config values are stored with Laravel's `encrypted` cast; `php artisan botpress:encrypt-config` encrypts existing plaintext rows (idempotent).
- Outbound requests have timeouts (`botpress.timeout` 30s, `botpress.connect_timeout` 10s).

### Fixed
- GET/HEAD requests forward the query string instead of sending it as a JSON body.

### Changed
- README documents the supported channel-web API (Botpress v12.0–v12.18, user id in path) and the 40-character user id limit, with source links.
- Requires PHP ^8.2 and Laravel 12 or 13.
- `composer.json` license corrected to `Apache-2.0` to match the LICENSE file.
- Default `allowed_paths` narrowed to `converse/*/**`, `mod/channel-web/messages/*/**`, `mod/channel-web/conversations/*/**`.
- Removed `.agent/`, `.gsd/`, `.gemini/` tooling directories from the repo.
- Added CI, `composer test`.
