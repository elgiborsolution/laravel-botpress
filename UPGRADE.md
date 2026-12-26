# Upgrade guide

## From 2.x to 3.0

Requires elgibor-solution/laravel-support ^1.0 (installed as a dependency), PHP ^8.3, Laravel 12 or 13.

### Config: routes

The bridge route settings moved into one `routes` block (same defaults: same URL, middleware and no route name):

```diff
-'route_prefix' => env('BOTPRESS_ROUTE_PREFIX', 'botpress'),
-'route_middleware' => ['api', 'auth:api'],
+'routes' => [
+    'enabled' => true,
+    'prefix' => env('BOTPRESS_ROUTE_PREFIX', 'botpress'),
+    'middleware' => ['api', 'auth:api'],
+],
```

`BOTPRESS_ROUTE_PREFIX` is unchanged. Customized removed keys (`route_prefix` different from `routes.prefix`, which reads the same `BOTPRESS_ROUTE_PREFIX`;
`route_middleware` other than `['api', 'auth:api']`) throw `LegacyConfigException` until they are moved: on HTTP
requests, in queue workers, `route:cache`/`optimize`/`config:cache` and `migrate`. Only maintenance commands
(`package:discover`, `vendor:publish`, `config:clear`, `cache:clear`, `optimize:clear`, `route:clear`, `about`,
`list`, `help`, `botpress:install`) warn instead, so you can fix the config. Untouched values from a 2.x published
config (same as the 2.x defaults) are ignored. Republish (`php artisan botpress:install --force`, which also
overwrites the published migrations with identical copies) or apply the diff.

`'routes' => ['enabled' => false]` registers no bridge route (new).

### Responses (optional)

Unchanged by default. Botpress's own responses are passed through unchanged in both modes. With
`ELGIBOR_RESPONSE_ENVELOPE=true` the package's own errors use laravel-support's envelope:

```diff
-{"message": "This action is unauthorized."}
+{"status": 403, "message": "This action is unauthorized.", "data": null, "errors": null}
-{"message": ""}
+{"status": 404, "message": "Not found.", "data": null, "errors": null}
-{"message": "Server Error"}
+{"status": 500, "message": "Server error.", "data": null, "errors": null}
```

### Commands

New `php artisan botpress:install [--force]`: publishes `botpress-config` and `botpress-migrations` (fixed file
names, so no duplicates) and prints the next steps. Existing files are kept unless `--force`.

## From 2.1.0 to 2.1.1
- Nothing required. If you published the migrations with an earlier version you have timestamped copies
  (`*_create_botpress_*_table.php`). Re-publishing now adds the fixed-name copies once; `php artisan migrate`
  records them without touching your tables, and rolling them back keeps the tables while the old copies are
  recorded as ran. You may keep or delete the old files.

## From 1.x to 2.0
- Requires PHP 8.2+ and Laravel 12 or 13.
- The bridge now requires an authenticated `api` guard user and the two permissions (README "Permissions"). Create them
  (`authentication:sync-permissions`) and grant them to roles, or change `botpress.route_middleware` / `botpress.permissions`.
- Only the default allow-listed paths are forwarded. If you used other Botpress endpoints, add them to
  `botpress.allowed_paths` in your published config (per-segment patterns, see above; not `Str::is`).
- GET requests now forward query parameters in the URL instead of a JSON body.
- Publish and run the new migration (`php artisan vendor:publish --tag=botpress-migrations`, then
  `php artisan migrate`; from 2.1.1 the published migrations skip tables that already exist).
- The Botpress user id is now `laravel-{auth id}`; previous Botpress-side user ids and conversations are not
  linked. Set `botpress.user_id_resolver` / `user_id_prefix` to keep your existing scheme.
- If you use `use_database_config`, run `php artisan botpress:encrypt-config` once after upgrading
  (plaintext rows make the bridge throw until you do), and write values via the `BotpressConfig` model.

