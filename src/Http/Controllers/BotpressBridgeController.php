<?php

namespace ESolution\Botpress\Http\Controllers;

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

        $userId = $this->botpressUserId($request);
        $data = $request->request->all();
        foreach (self::USER_KEYS as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = $userId;
            }
        }

        $owners = app(ConversationOwners::class);
        $scoped = null;
        if (preg_match(self::USER_SCOPED, $path, $m)) {
            // Whatever user id the caller put in the path is replaced by their own.
            $rest = $m[4] ?? '';
            $path = $m[1] . '/' . rawurlencode($userId) . $rest;
            $scoped = ['bot' => $m[2], 'kind' => $m[3], 'rest' => $rest];

            foreach ($this->conversationIds($scoped, $data) as $conversationId) {
                abort_unless($owners->owns($scoped['bot'], $conversationId, $userId), 403);
            }
        }

        $headers = $this->getFilteredHeaders($request);

        $response = $this->botpress->forwardRequest($method, $path, $data, $headers, $request->query->all());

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

        return (string) ($resolver ? app($resolver)($user) : config('botpress.user_id_prefix', 'laravel-') . $user->getAuthIdentifier());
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
