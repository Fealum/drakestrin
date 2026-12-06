<?php

namespace App\Repositories\User;

use App\Data\User\MemberDashboard;
use App\Models\Board\Post;
use App\Models\Board\PostDraft;
use App\Models\Board\Thread;
use App\Models\User;
use App\Services\Board\PostDraftService;
use App\Services\Board\ThreadReadService;
use Illuminate\Support\Facades\Gate;

class MemberDashboardRepository
{
    private const ITEM_LIMIT = 3;

    public function __construct(
        private PostDraftService $drafts,
        private ThreadReadService $reads,
        private ConversationRepository $conversations,
    ) {}

    public function forUser(User $user): MemberDashboard
    {
        $gate = Gate::forUser($user);
        $threads = $user->subscribedThreads()
            ->with('board.parent')
            ->orderByDesc('threads.last_post_at')
            ->orderByDesc('thread_subscriptions.id')
            ->lazy(25)
            ->filter(fn (Thread $thread) => $gate->allows('view', $thread))
            ->take(self::ITEM_LIMIT)
            ->collect();

        $unreadThreads = $threads->isEmpty() ? collect() : $this->reads->unreadThreadIds($threads, $user);
        $firstUnreadPosts = $threads->whereIn('id', $unreadThreads)->mapWithKeys(fn (Thread $thread) => [
            $thread->id => $this->reads->firstUnreadPost($thread, $user)?->id,
        ]);

        $drafts = PostDraft::query()->forUser($user)
            ->with('thread.board.parent')
            ->latest('updated_at')->orderByDesc('id')
            ->lazy(25)
            ->filter(fn (PostDraft $draft) => $this->drafts->hasContent($draft)
                && (! $draft->thread_id || ($draft->thread && $gate->allows('view', $draft->thread)
                    && $gate->allows('create', [Post::class, $draft->thread]))))
            ->take(self::ITEM_LIMIT)
            ->collect();

        return new MemberDashboard($threads, $firstUnreadPosts, $drafts, $this->conversations->forUser($user, self::ITEM_LIMIT));
    }
}
