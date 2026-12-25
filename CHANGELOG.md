# Changelog

All notable changes to this project are documented here. Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [2.0.0] - Unreleased

### Security
- Bridge route now requires authentication (`['api', 'auth:api']`, configurable via `botpress.route_middleware`).
- Bridge route authorizes every request: `Botpress.Conversations.View` (GET/HEAD) or `Botpress.Conversations.Send` (other methods); names configurable in `botpress.permissions`.
- Only allow-listed Botpress paths are forwarded (`botpress.allowed_paths`, default: converse + channel-web); paths with `..` segments are rejected.
- The caller's `Cookie` and CSRF headers are no longer forwarded to Botpress.
- Outbound requests have timeouts (`botpress.timeout` 30s, `botpress.connect_timeout` 10s).

### Fixed
- GET/HEAD requests forward the query string instead of sending it as a JSON body.

### Changed
- Requires PHP ^8.2 and Laravel 12 or 13.
- `composer.json` license corrected to `Apache-2.0` to match the LICENSE file.
- Added CI, `composer test`.
