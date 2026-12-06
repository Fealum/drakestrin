<?php

namespace App\Repositories\Notifications;

use App\Models\Board\ThreadSubscription;
use App\Models\User;
use App\Services\Board\ThreadReadService;
use Illuminate\Support\Facades\Gate;

class UnreadThreadRepository
{
    public function __construct(private ThreadReadService $reads) {}

    public function hasUnreadSubscription(User $user): bool
    {
        $gate = Gate::forUser($user);

        foreach (ThreadSubscription::query()->where('user_id', $user->id)->with('thread.board')->lazyById(100)->chunk(100) as $subscriptions) {
            $threads = $subscriptions->pluck('thread')->filter()->collect();
            if ($threads->isEmpty()) {
                continue;
            }

            $unread = $this->reads->unreadThreadIds($threads, $user);
            if ($threads->contains(fn ($thread) => $unread->contains($thread->id) && $gate->allows('view', $thread))) {
                return true;
            }
        }

        return false;
    }
}
