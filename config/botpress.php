<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Botpress Server URL
    |--------------------------------------------------------------------------
    |
    | The base URL of your Botpress v12 Community Edition server.
    | e.g., http://localhost:3000
    |
    */
    'server_url' => env('BOTPRESS_SERVER_URL', 'http://localhost:3000'),

    /*
    |--------------------------------------------------------------------------
    | Botpress API Token
    |--------------------------------------------------------------------------
    |
    | Your Botpress Personal Access Token or Bot Token for authentication.
    |
    */
    'api_token' => env('BOTPRESS_API_TOKEN'),

    /*
    |--------------------------------------------------------------------------
    | API Bridge Route Prefix
    |--------------------------------------------------------------------------
    |
    | The prefix for the routes that will bridge to the Botpress API.
    | e.g., 'botpress' results in 'example.com/botpress/api/v1/...'
    |
    */
    'route_prefix' => env('BOTPRESS_ROUTE_PREFIX', 'botpress'),

    /*
    |--------------------------------------------------------------------------
    | Bridge Route Middleware, Permissions and Allowed Paths
    |--------------------------------------------------------------------------
    |
    | The bridge forwards requests with the server's Botpress credentials, so
    | it requires an authenticated user and a permission by default.
    | GET/HEAD requests need 'view', all other methods need 'send'.
    | Set a permission to null to skip that check.
    |
    | Only paths matching 'allowed_paths' (relative to the Botpress server root)
    | are forwarded. Patterns match per segment: '*' is exactly one segment,
    | a trailing '**' is zero or more segments. ['**'] forwards everything
    | (this exposes admin endpoints to anyone holding the permission).
    |
    */
    'route_middleware' => ['api', 'auth:api'],

    'permissions' => [
        'view' => 'Botpress.Conversations.View',
        'send' => 'Botpress.Conversations.Send',
    ],

    'allowed_paths' => [
        'api/v1/bots/*/converse/*/**',
        'api/v1/bots/*/mod/channel-web/messages/*/**',
        'api/v1/bots/*/mod/channel-web/conversations/*/**',
    ],

    /*
    |--------------------------------------------------------------------------
    | Botpress User Identity
    |--------------------------------------------------------------------------
    |
    | The Botpress user id is always derived from the authenticated user; any
    | user id in the path (converse/{id}, channel-web messages|conversations/{id})
    | or body/query (userId, webUserId, user_id) is overridden.
    | Default: user_id_prefix . auth()->id() if that is <= 40 chars of
    | [A-Za-z0-9_-] (Botpress v12 limit), otherwise prefix + the first
    | (40 - prefix length) hex chars of sha256(id). The prefix must be at most
    | 20 chars of [A-Za-z0-9_-]. Set user_id_resolver to an
    | invokable class name (receives the user, returns a string) to customize.
    |
    | Conversation ids are only accepted if a user-scoped Botpress response
    | returned them to the same user before (stored in conversations_table).
    |
    */
    'user_id_prefix' => env('BOTPRESS_USER_ID_PREFIX', 'laravel-'),
    'user_id_resolver' => null,
    'conversations_table' => env('BOTPRESS_CONVERSATIONS_TABLE', 'botpress_conversations'),

    /*
    |--------------------------------------------------------------------------
    | Outbound HTTP Timeouts (seconds)
    |--------------------------------------------------------------------------
    */
    'timeout' => env('BOTPRESS_TIMEOUT', 30),
    'connect_timeout' => env('BOTPRESS_CONNECT_TIMEOUT', 10),

    /*
    |--------------------------------------------------------------------------
    | Database Configuration Storage
    |--------------------------------------------------------------------------
    |
    | Whether to allow overriding configuration from the database.
    |
    */
    'use_database_config' => env('BOTPRESS_USE_DATABASE_CONFIG', false),

    /*
    |--------------------------------------------------------------------------
    | Database Table Name
    |--------------------------------------------------------------------------
    |
    | The name of the table used to store Botpress configurations.
    |
    */
    'table_name' => env('BOTPRESS_CONFIG_TABLE', 'botpress_configs'),

    /*
    |--------------------------------------------------------------------------
    | Authentication Type
    |--------------------------------------------------------------------------
    |
    | The authentication method to use with your Botpress instance.
    | Options: 'bearer' (Cloud), 'jwt' (CE), 'basic' (CE), 'none' (CE dev)
    |
    */
    'auth_type' => env('BOTPRESS_AUTH_TYPE', 'basic'),

    /*
    |--------------------------------------------------------------------------
    | JWT Authentication Settings (for Botpress CE)
    |--------------------------------------------------------------------------
    |
    | JWT secret key for generating tokens when using Botpress CE with JWT auth.
    | JWT expiry time in seconds (default: 1 hour).
    |
    */
    'auth_secret' => env('BOTPRESS_AUTH_SECRET'),
    'jwt_expiry' => env('BOTPRESS_JWT_EXPIRY', 3600),

    /*
    |--------------------------------------------------------------------------
    | Basic Authentication Settings (for Botpress CE)
    |--------------------------------------------------------------------------
    |
    | Username and password for basic authentication with Botpress CE.
    |
    */
    'auth_username' => env('BOTPRESS_AUTH_USERNAME'),
    'auth_password' => env('BOTPRESS_AUTH_PASSWORD'),
];
