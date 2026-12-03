<?php

namespace App\Repositories\Board;

use App\Models\Board\Thread;
use Illuminate\Pagination\LengthAwarePaginator;

class ThreadPageRepository
{
    public function paginate(Thread $thread, int|string $page): LengthAwarePaginator
    {
        $postCount = $thread->posts()->count();
        $lastPage = Thread::lastPage($postCount);
        $page = $page === 'last' ? $lastPage : $page;
        abort_unless(ctype_digit((string) $page) && $page >= 1 && $page <= $lastPage, 404);
        $page = (int) $page;

        $posts = $thread->posts()->chaperone('thread')->with([
            'author',
            'character',
            'transfers.items.item',
            'transfers.reversal',
            'elements.message',
            'elements.transfer.items.item',
            'elements.transfer.recipient',
            'elements.transfer.reversal',
            'elements.transfer.sender',
            'elements.sceneTransition.endedScene.location',
            'elements.sceneTransition.startedScene.location',
            'elements.poll.options.participations.user',
            'elements.poll.participations',
        ])->forPage($page, Thread::POSTS_PER_PAGE)->get();

        return new LengthAwarePaginator($posts, $postCount, Thread::POSTS_PER_PAGE, $page, [
            'path' => route('thread.view', $thread),
        ]);
    }
}
