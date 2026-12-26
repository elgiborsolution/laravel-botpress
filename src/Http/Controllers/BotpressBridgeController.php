<?php

namespace ESolution\Botpress\Http\Controllers;

use Dedoc\Scramble\Attributes\Response;
use ESolution\Botpress\BotpressService;
use ESolution\Botpress\Support\ConversationOwners;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class BotpressBridgeController extends Controller
{
    /** Path prefixes whose next segment is the Botpress user id. */
    protected const USER_SCOPED = '#^(api/v1/bots/([^/]+)/(converse|mod/channel-web/messages|mod/channel-web/conversations))/[^/]+(/.*)?$#';

    /** Body keys that carry a Botpress user id or conversation id. */
    protected const USER_KEYS = ['userId', 'webUserId', 'user_id'];
    protected const CONVERSATION_KEYS = ['conversationId', 'convoId'];

    protected $botpress;

    public function __construct(BotpressService $botpress)
    {
        $this->botpress = $botpress;
    }

    /**
     * Forward a request to the Botpress server.
     *
     * Catch-all route: accepts GET, HEAD, POST, PUT, PATCH, DELETE and OPTIONS (HEAD and OPTIONS are not listed in this spec).
     * GET/HEAD require `botpress.permissions.view` (default `Botpress.Conversations.View`); all other methods
     * require `botpress.permissions.send` (default `Botpress.Conversations.Send`). Only paths matching
     * `botpress.allowed_paths` are forwarded (others: 404). The Botpress user id in the path, body or query is
     * replaced by the authenticated user's id; channel-web conversation ids not previously returned to the same
     * user get 403. The query string and JSON/form body are forwarded as-is, and Botpress's status, body and
     * headers are returned unchanged.
     *
     * @param  string  $any  Botpress path relative to the server root, e.g. `api/v1/bots/{botId}/converse/{userId}`.
     */
    #[Response(200, 'Botpress response, passed through unchanged (status, body and headers).', type: 'mixed')]
    public function handle(Request $request, $any)
    {
        $method = $request->method();

        $permission = config('botpress.permissions.' . (in_array($method, ['GET', 'HEAD'], true) ? 'view' : 'send'));
        if ($permission) {
            Gate::authorize($permission);
        }

        $path = ltrim($any, '/');
        abort_unless($this->isAllowedPath($path, $request), 404);

        $userId = $this->botpressUserId($request);
        $data = $request->request->all();
        $query = $request->query->all();
        foreach (self::USER_KEYS as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = $userId;
            }
            if (array_key_exists($key, $query)) {
                $query[$key] = $userId;
            }
        }

        $owners = app(ConversationOwners::class);
        $scoped = null;
        if (preg_match(self::USER_SCOPED, $path, $m)) {
            // Whatever user id the caller put in the path is replaced by their own.
            $rest = $m[4] ?? '';
            $path = $m[1] . '/' . rawurlencode($userId) . $rest;
            $scoped = ['bot' => $m[2], 'kind' => $m[3], 'rest' => $rest];

            foreach (array_merge($this->conversationIds($scoped, $data), $this->conversationIds($scoped, $query)) as $conversationId) {
                abort_unless($owners->owns($scoped['bot'], $conversationId, $userId), 403);
            }
        }

        $headers = $this->getFilteredHeaders($request);

        $response = $this->botpress->forwardRequest($method, $path, $data, $headers, $query);

        if ($scoped && $scoped['kind'] === 'mod/channel-web/conversations' && $response->successful()) {
            foreach ($this->returnedConversationIds((array) $response->json()) as $conversationId) {
                $owners->record($scoped['bot'], $conversationId, $userId);
            }
        }

        return response($response->body(), $response->status())
            ->withHeaders($this->getForwardedHeaders($response->headers()));
    }

    /**
     * Botpress user id for the authenticated user: a configured invokable class, else prefix + auth id.
     */
    protected function botpressUserId(Request $request): string
    {
        $user = $request->user();
        abort_if($user === null, 401);

        $resolver = config('botpress.user_id_resolver');
        if ($resolver) {
            return (string) app($resolver)($user);
        }

        return $this->defaultBotpressUserId((string) config('botpress.user_id_prefix', 'laravel-'), (string) $user->getAuthIdentifier());
    }

    /**
     * prefix + id when it fits Botpress v12's 40-char limit, else prefix + deterministic sha256 slice.
     */
    protected function defaultBotpressUserId(string $prefix, string $id): string
    {
        if (! preg_match('/^[A-Za-z0-9_-]{0,20}$/', $prefix)) {
            throw new \InvalidArgumentException('botpress.user_id_prefix must be at most 20 characters of A-Z a-z 0-9 _ -');
        }

        if (strlen($prefix . $id) <= 40 && preg_match('/^[A-Za-z0-9_-]+$/', $id)) {
            return $prefix . $id;
        }

        return $prefix . substr(hash('sha256', $id), 0, 40 - strlen($prefix));
    }

    /**
     * Conversation ids named by the request (path segment after the user id, or body keys).
     */
    protected function conversationIds(array $scoped, array $data): array
    {
        $ids = [];
        $segment = explode('/', ltrim($scoped['rest'], '/'))[0];
        if ($scoped['kind'] === 'mod/channel-web/conversations' && ! in_array($segment, ['', 'new', 'list'], true)) {
            $ids[] = rawurldecode($segment);
        }
        foreach (self::CONVERSATION_KEYS as $key) {
            if (isset($data[$key]) && is_scalar($data[$key])) {
                $ids[] = (string) $data[$key];
            }
        }

        return $ids;
    }

    /**
     * Conversation ids in a user-scoped Botpress response (new: {convoId}; list: [{id}, ...]).
     */
    protected function returnedConversationIds(array $json): array
    {
        $ids = [];
        foreach (self::CONVERSATION_KEYS as $key) {
            if (isset($json[$key]) && is_scalar($json[$key])) {
                $ids[] = (string) $json[$key];
            }
        }
        $list = $json['conversations'] ?? (array_is_list($json) ? $json : []);
        foreach ((array) $list as $item) {
            if (is_array($item) && isset($item['id']) && is_scalar($item['id'])) {
                $ids[] = (string) $item['id'];
            }
        }

        return $ids;
    }

    /**
     * Only forward allow-listed paths. The decoded path is split into segments, each of
     * which must be a plain token; patterns match per segment ('*' = one segment,
     * trailing '**' = zero or more segments), so encoded '/', '?', '#', '\\' or dot
     * segments can never widen a match or truncate the outgoing URL.
     */
    protected function isAllowedPath(string $path, Request $request): bool
    {
        $rawPath = strtok($request->getRequestUri(), '?');
        if (preg_match('/%(2f|5c|23|3f|25|2e|00)/i', $rawPath)) {
            return false;
        }

        $segments = explode('/', $path);
        foreach ($segments as $segment) {
            if (! preg_match('/^[A-Za-z0-9_\-.~@:+=,]+$/', $segment) || $segment === '.' || $segment === '..') {
                return false;
            }
        }

        foreach ((array) config('botpress.allowed_paths', []) as $pattern) {
            if ($this->matchesSegments(explode('/', $pattern), $segments)) {
                return true;
            }
        }

        return false;
    }

    protected function matchesSegments(array $pattern, array $segments): bool
    {
        foreach ($pattern as $i => $part) {
            if ($part === '**' && $i === count($pattern) - 1) {
                return true;
            }
            if (! isset($segments[$i]) || ($part !== '*' && $part !== $segments[$i])) {
                return false;
            }
        }

        return count($segments) === count($pattern);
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
