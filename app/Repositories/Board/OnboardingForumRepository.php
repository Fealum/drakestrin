<?php

namespace App\Repositories\Board;

use App\Data\Board\OnboardingBoardSuggestion;
use App\Models\Board\Board;
use App\Models\Board\Post;
use App\Models\Board\Thread;
use App\Models\User;
use App\Models\User\Character;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

class OnboardingForumRepository
{
    /** @return Collection<int, OnboardingBoardSuggestion> */
    public function suggestedBoards(User $user, Character $character): Collection
    {
        $descriptions = config('onboarding.board_descriptions');
        $originBoardId = $character->origin_outside_realm
            ? config('onboarding.outside_board_id')
            : (config('onboarding.province_board_ids')[$character->origin_territory_id] ?? null);
        if ($originBoardId !== null) {
            $description = $character->origin_outside_realm
                ? 'Hier spielt, was jenseits des Reichs geschieht.'
                : 'Dies ist das Unterforum Deiner Herkunftsprovinz.';
            $descriptions = [$originBoardId => $description] + $descriptions;
        }

        $gate = Gate::forUser($user);
        $boards = Board::query()->whereKey(array_keys($descriptions))->get()
            ->filter(fn (Board $board) => $gate->allows('view', $board) && $gate->allows('createThread', $board))
            ->keyBy('id');

        return collect($descriptions)->only($boards->keys()->all())
            ->map(fn (string $description, int $id) => new OnboardingBoardSuggestion($boards->get($id), $description))
            ->values();
    }

    public function openThreads(User $user): Collection
    {
        $ids = config('onboarding.open_thread_ids');
        $threads = Thread::query()->with('board')->whereKey($ids)->get()->keyBy('id');
        $gate = Gate::forUser($user);

        return collect($ids)->map(fn (int $id) => $threads->get($id))
            ->filter(fn (?Thread $thread) => $thread && $gate->allows('view', $thread) && $gate->allows('create', [Post::class, $thread]));
    }
}
