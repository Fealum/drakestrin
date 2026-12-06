<?php

namespace App\Data\User;

use App\Models\Board\PostDraft;
use App\Models\Board\Thread;
use Illuminate\Support\Collection;

final readonly class MemberDashboard
{
    /**
     * @param  Collection<int, Thread>  $threads
     * @param  Collection<int, int|null>  $firstUnreadPosts
     * @param  Collection<int, PostDraft>  $drafts
     * @param  Collection<int, ConversationSummary>  $conversations
     */
    public function __construct(
        public Collection $threads,
        public Collection $firstUnreadPosts,
        public Collection $drafts,
        public Collection $conversations,
    ) {}
}
