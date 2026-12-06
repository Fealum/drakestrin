<?php

namespace App\Repositories\Notifications;

use App\Data\Notifications\PushSubscriptionData;
use App\Models\Board\Post;
use App\Models\User;
use App\Models\User\Message;
use App\Models\User\WebPushSubscription;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class PushSubscriptionRepository
{
    public function ownedBy(User $user): Builder
    {
        return WebPushSubscription::query()->ownedBy($user);
    }

    public function forThreadReply(Post $post): Builder
    {
        return WebPushSubscription::query()
            ->join('thread_subscriptions', 'thread_subscriptions.user_id', '=', 'web_push_subscriptions.user_id')
            ->where('thread_subscriptions.thread_id', $post->thread_id)
            ->where('web_push_subscriptions.user_id', '<>', $post->user_id)
            ->where('web_push_subscriptions.thread_replies', true)
            ->when(config('webpush.pilot_user_ids'), fn (Builder $query, array $pilot) => $query->whereIn('web_push_subscriptions.user_id', $pilot))
            ->select('web_push_subscriptions.id', 'thread_subscriptions.id as thread_subscription_id');
    }

    public function forPrivateMessage(Message $message): Builder
    {
        return WebPushSubscription::query()
            ->where('user_id', $message->recipient_user_id)
            ->where('private_messages', true)
            ->when(config('webpush.pilot_user_ids'), fn (Builder $query, array $pilot) => $query->whereIn('user_id', $pilot))
            ->select('id');
    }

    public function register(User $user, ?string $currentId, PushSubscriptionData $data): WebPushSubscription
    {
        return DB::transaction(function () use ($user, $currentId, $data) {
            $current = $currentId ? $this->ownedBy($user)->lockForUpdate()->find($currentId) : null;
            $keys = ['public_key' => $data->publicKey, 'auth_token' => $data->authToken];

            $device = WebPushSubscription::query()->firstOrCreate(
                ['endpoint_hash' => hash('sha256', $data->endpoint)],
                $keys + [
                    'user_id' => $user->id,
                    'endpoint' => $data->endpoint,
                    'thread_replies' => $current?->thread_replies ?? true,
                    'private_messages' => $current?->private_messages ?? true,
                ],
            );

            // An endpoint can only be updated by its owner.
            abort_if($device->user_id !== $user->id, 409);

            if (! $device->wasRecentlyCreated) {
                $device->update($keys);
            }

            if ($current && ! $current->is($device)) {
                $current->delete();
            }

            return $device;
        }, attempts: 3);
    }
}
