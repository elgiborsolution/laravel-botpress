<?php

namespace ESolution\Botpress\Support;

use Illuminate\Support\Facades\DB;

/**
 * Local map of Botpress conversation id => Botpress user id, filled from
 * user-scoped Botpress responses and checked before forwarding any request
 * that names a conversation.
 */
class ConversationOwners
{
    public function owns(string $botId, string $conversationId, string $userId): bool
    {
        return $this->table()
            ->where('bot_id', $botId)
            ->where('conversation_id', $conversationId)
            ->where('botpress_user_id', $userId)
            ->exists();
    }

    public function record(string $botId, string $conversationId, string $userId): void
    {
        // First owner wins; an id already mapped to someone else is never reassigned.
        $this->table()->insertOrIgnore([
            'bot_id' => $botId,
            'conversation_id' => $conversationId,
            'botpress_user_id' => $userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function table()
    {
        return DB::table(config('botpress.conversations_table', 'botpress_conversations'));
    }
}
