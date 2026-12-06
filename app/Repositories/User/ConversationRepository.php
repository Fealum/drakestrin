<?php

namespace App\Repositories\User;

use App\Data\User\ConversationSummary;
use App\Data\User\CreateMessageData;
use App\Models\User;
use App\Models\User\Message;
use Illuminate\Database\Eloquent\Collection as ModelCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ConversationRepository
{
    public function hasUnread(User $user): bool
    {
        return Message::query()->unreadFor($user)->exists();
    }

    /** @return ModelCollection<int, Message> */
    public function between(User $viewer, User $other): ModelCollection
    {
        return Message::query()->involving($viewer)->involving($other)
            ->orderByDesc('created_at')->orderByDesc('id')->get();
    }

    public function markRead(User $user, array $messageIds): void
    {
        Message::query()->unreadFor($user)->whereKey($messageIds)->update(['view' => 1]);
    }

    public function createMessage(User $sender, User $recipient, CreateMessageData $data): Message
    {
        $message = $sender->sentMessages()->make(['view' => 0, 'message' => $data->message]);
        $message->recipient()->associate($recipient);
        $message->save();

        return $message;
    }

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
