<?php

namespace App\Repositories\User;

use App\Data\User\ConversationSummary;
use App\Models\User;
use App\Models\User\Message;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ConversationRepository
{
    /** @return Collection<int, ConversationSummary> */
    public function forUser(User $user, ?int $limit = null): Collection
    {
        $messages = Message::query()->involving($user)
            ->select('id', 'created_at')
            ->selectRaw('CASE WHEN sender_user_id = ? THEN recipient_user_id ELSE sender_user_id END AS other_user_id', [$user->id]);

        $ranked = DB::query()->fromSub($messages, 'participant_messages')
            ->select('id', 'other_user_id')
            ->selectRaw('COUNT(*) OVER (PARTITION BY other_user_id) AS message_count')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY other_user_id ORDER BY created_at DESC, id DESC) AS message_rank');

        return Message::query()
            ->joinSub($ranked, 'conversations', 'conversations.id', '=', 'messages.id')
            ->join('users as other_user', 'other_user.id', '=', 'conversations.other_user_id')
            ->where('conversations.message_rank', 1)
            ->select('messages.*', 'conversations.message_count')
            ->with(['sender', 'recipient'])
            ->orderByDesc('messages.created_at')
            ->orderByDesc('messages.id')
            ->when($limit !== null, fn ($query) => $query->limit($limit))
            ->get()
            ->map(fn (Message $message) => new ConversationSummary(
                $message,
                $message->sender_user_id === $user->id ? $message->recipient : $message->sender,
                (int) $message->message_count,
            ));
    }
}
