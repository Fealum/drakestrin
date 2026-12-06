<?php

namespace App\Services\Notifications;

use App\Data\Notifications\PushTarget;
use App\Models\Board\Post;
use App\Models\User;
use App\Models\User\Message;
use App\Services\Board\ThreadReadService;
use App\Support\PushKind;
use Illuminate\Support\Facades\Gate;

class PushTargets
{
    public function __construct(private ThreadReadService $reads) {}

    public function resolve(PushKind $kind, int $contentId, User $recipient): ?PushTarget
    {
        return match ($kind) {
            PushKind::ThreadReply => $this->threadReply($contentId, $recipient),
            PushKind::PrivateMessage => $this->privateMessage($contentId, $recipient),
        };
    }

    private function threadReply(int $id, User $recipient): ?PushTarget
    {
        $post = Post::query()->with('thread.board')->find($id);
        $thread = $post?->thread;
        if (! $thread || $post->user_id === $recipient->id || Gate::forUser($recipient)->denies('view', $thread)) {
            return null;
        }

        return new PushTarget('post.view', $post->id, $thread->id, ! $this->reads->hasReadThrough($recipient, $thread, $post->id));
    }

    private function privateMessage(int $id, User $recipient): ?PushTarget
    {
        $message = Message::query()->where('recipient_user_id', $recipient->id)->with('sender')->find($id);
        if (! $message?->sender || $message->sender_user_id === $recipient->id) {
            return null;
        }

        return new PushTarget('conversation.view', $message->sender_user_id, $message->sender_user_id, $message->isUnreadFor($recipient));
    }
}
