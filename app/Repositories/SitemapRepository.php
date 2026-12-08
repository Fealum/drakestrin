<?php

namespace App\Repositories;

use App\Models\Board\Board;
use App\Models\Board\Thread;
use App\Repositories\Library\PageRepository;
use App\Support\Seo;
use Generator;
use Illuminate\Support\Facades\Gate;

class SitemapRepository
{
    public function __construct(private PageRepository $pages) {}

    public function urls(): Generator
    {
        foreach (array_keys(Seo::LANDING_PAGES) as $route) {
            yield Seo::url($route);
        }

        foreach ($this->pages->tree(null)->publishedPages() as $page) {
            yield Seo::url('library.view', $page->libraryParameters());
        }

        $boards = Board::query()->get(['id', 'parent_id'])->keyBy('id');
        foreach ($boards as $board) {
            $board->setRelation('parent', $boards->get($board->parent_id));
        }

        $guestGate = Gate::forUser(null);
        $threads = Thread::query()->select(['id', 'board_id'])->withCount('posts')->lazyById(250);

        foreach ($threads as $thread) {
            $thread->setRelation('board', $boards->get($thread->board_id));
            if (! $guestGate->allows('view', $thread)) {
                continue;
            }

            $lastPage = Thread::lastPage($thread->posts_count);
            for ($page = 1; $page <= $lastPage; $page++) {
                yield Seo::threadUrl($thread->id, $page);
            }
        }
    }
}
