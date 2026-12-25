<?php

namespace ESolution\Botpress\Http\Controllers;

use ESolution\Botpress\BotpressService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class BotpressBridgeController extends Controller
{
    protected $botpress;

    public function __construct(BotpressService $botpress)
    {
        $this->botpress = $botpress;
    }

    /**
     * Handle the bridged API request.
     */
    public function handle(Request $request, $any)
    {
        $method = $request->method();

        $permission = config('botpress.permissions.' . (in_array($method, ['GET', 'HEAD'], true) ? 'view' : 'send'));
        if ($permission) {
            Gate::authorize($permission);
        }

        $path = ltrim($any, '/');
        abort_unless($this->isAllowedPath($path), 404);

        $data = $request->request->all();
        $headers = $this->getFilteredHeaders($request);

        $response = $this->botpress->forwardRequest($method, $path, $data, $headers, $request->query->all());

        return response($response->body(), $response->status())
            ->withHeaders($this->getForwardedHeaders($response->headers()));
    }

    /**
     * Only forward allow-listed paths; reject dot segments so a pattern cannot be escaped.
     */
    protected function isAllowedPath(string $path): bool
    {
        if (in_array('..', explode('/', str_replace('\\', '/', $path)), true)) {
            return false;
        }

        foreach ((array) config('botpress.allowed_paths', []) as $pattern) {
            if (Str::is($pattern, $path)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Filter request headers to forward.
     */
    protected function getFilteredHeaders(Request $request): array
    {
        // Exclude headers that should not be forwarded or will be added by HttpClient
        // Never forward the caller's credentials/session to Botpress.
        $exclude = ['host', 'content-length', 'authorization', 'cookie', 'x-xsrf-token', 'x-csrf-token'];

        return collect($request->headers->all())
            ->mapWithKeys(fn($value, $key) => [strtolower($key) => $value[0]])
            ->except($exclude)
            ->toArray();
    }

    /**
     * Extract headers from Botpress response to return to client.
     */
    protected function getForwardedHeaders(array $headers): array
    {
        $exclude = ['transfer-encoding', 'content-length', 'connection'];

        return collect($headers)
            ->mapWithKeys(fn($value, $key) => [strtolower($key) => $value[0]])
            ->except($exclude)
            ->toArray();
    }
}
