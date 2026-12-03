<?php

namespace App\Http\Controllers;

use App\Models\Board\Board;
use App\Models\Board\Thread;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class LegacyForumController extends Controller
{
    public function thread(Request $request): RedirectResponse
    {
        $id = $this->positiveInteger($request->query('threadid'));
        $thread = Thread::query()->findOrFail($id);
        abort_unless(Gate::allows('view', $thread), 404);

        $page = $this->positiveInteger($request->query('page', 1));
        abort_if($page > 1 && $page > Thread::lastPage($thread->posts()->count()), 404);

        return to_route('thread.view', ['thread' => $thread, 'page' => $page > 1 ? $page : null], 301);
    }

    public function board(Request $request): RedirectResponse
    {
        $board = Board::query()->findOrFail($this->positiveInteger($request->query('boardid')));
        abort_unless(Gate::allows('view', $board), 404);

        return to_route('board.view', $board, 301);
    }

    private function positiveInteger(mixed $value): int
    {
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($number === false, 404);

        return $number;
    }
}
