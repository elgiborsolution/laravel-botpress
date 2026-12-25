<?php

namespace ESolution\Botpress;

use ESolution\Botpress\Auth\AuthStrategyInterface;
use ESolution\Botpress\Auth\BearerTokenStrategy;
use ESolution\Botpress\Auth\JwtStrategy;
use ESolution\Botpress\Auth\BasicAuthStrategy;
use ESolution\Botpress\Auth\NoAuthStrategy;
use ESolution\Botpress\Models\BotpressConfig;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class BotpressService
{
    /**
     * Get the Botpress server URL from config or database.
     */
    public function getServerUrl(): string
    {
        if (config('botpress.use_database_config')) {
            $value = $this->dbConfig(['server_url'])['server_url'] ?? null;

            if ($value !== null) {
                return $value;
            }
        }

        return config('botpress.server_url');
    }

    /**
     * Get the Botpress API token from config or database.
     */
    public function getApiToken(): ?string
    {
        if (config('botpress.use_database_config')) {
            $value = $this->dbConfig(['api_token'])['api_token'] ?? null;

            if ($value !== null) {
                return $value;
            }
        }

        return config('botpress.api_token');
    }

    /**
     * Read decrypted values from the config table, keyed by name.
     */
    protected function dbConfig(array $keys): array
    {
        try {
            return BotpressConfig::query()->whereIn('key', $keys)->get()->pluck('value', 'key')->toArray();
        } catch (DecryptException $e) {
            throw new RuntimeException('Botpress config table holds unencrypted values; run "php artisan botpress:encrypt-config".', 0, $e);
        }
    }

    /**
     * Get authentication configuration from config or database.
     */
    protected function getAuthConfig(): array
    {
        $config = [
            'auth_type' => config('botpress.auth_type', 'bearer'),
            'api_token' => $this->getApiToken(),
            'auth_secret' => config('botpress.auth_secret'),
            'jwt_expiry' => config('botpress.jwt_expiry', 3600),
            'auth_username' => config('botpress.auth_username'),
            'auth_password' => config('botpress.auth_password'),
        ];

        // Override with database config if enabled
        if (config('botpress.use_database_config')) {
            $config = array_merge($config, $this->dbConfig(['auth_type', 'auth_secret', 'jwt_expiry', 'auth_username', 'auth_password']));
        }

        return $config;
    }

    /**
     * Resolve the authentication strategy based on config.
     */
    protected function resolveAuthStrategy(): AuthStrategyInterface
    {
        $authConfig = $this->getAuthConfig();
        $authType = $authConfig['auth_type'] ?? 'bearer';

        return match ($authType) {
            'jwt' => new JwtStrategy(),
            'basic' => new BasicAuthStrategy(),
            'none' => new NoAuthStrategy(),
            default => new BearerTokenStrategy(),
        };
    }

    /**
     * Forward the request to Botpress server.
     */
    public function forwardRequest(string $method, string $path, array $data = [], array $headers = [], array $query = [])
    {
        $url = rtrim($this->getServerUrl(), '/') . '/' . ltrim($path, '/');

        // Create base HTTP client with headers; never wait on Botpress indefinitely
        $request = Http::withHeaders($headers)
            ->timeout((int) config('botpress.timeout', 30))
            ->connectTimeout((int) config('botpress.connect_timeout', 10));

        // Apply authentication strategy
        $authStrategy = $this->resolveAuthStrategy();
        $authConfig = $this->getAuthConfig();
        $request = $authStrategy->applyAuthentication($request, $authConfig);

        $options = ['query' => $query];
        if (! in_array(strtoupper($method), ['GET', 'HEAD'], true)) {
            $options['json'] = $data;
        }

        return $request->send($method, $url, $options);
    }
}
