<?php

namespace App\Services\Notifications;

use App\Jobs\SendWebPush;
use App\Models\Board\Post;
use App\Models\User\Message;
use App\Repositories\Notifications\PushSubscriptionRepository;
use App\Support\PushKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Queue;

class QueueWebPush
{
    public function __construct(private PushSubscriptionRepository $subscriptions) {}

    public function threadReply(Post $post): void
    {
        if (WebPushConfiguration::enabled()) {
            $this->enqueue($this->subscriptions->forThreadReply($post), PushKind::ThreadReply, $post->id);
        }
    }

    public function privateMessage(Message $message): void
    {
        if (WebPushConfiguration::enabled() && $message->sender_user_id !== $message->recipient_user_id) {
            $this->enqueue($this->subscriptions->forPrivateMessage($message), PushKind::PrivateMessage, $message->id);
        }
    }

    private function enqueue(Builder $devices, PushKind $kind, int $contentId): void
    {
        $expiresAt = now()->addDay()->timestamp;
        $devices->chunkById(100, function ($chunk) use ($kind, $contentId, $expiresAt) {
            $jobs = $chunk->map(fn ($device) => new SendWebPush(
                $kind, $contentId, $device->id, $expiresAt, $device->thread_subscription_id ?? null,
            ));
            // Insert into the same default database connection as the publication transaction.
            Queue::connection('database')->bulk($jobs->all(), queue: SendWebPush::QUEUE);
        }, 'web_push_subscriptions.id', 'id');
    }
}
