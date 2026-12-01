<?php

namespace App\Http\Controllers;

use App\Models\Access\Permission;
use App\Models\Board\Board;
use App\Models\Board\Thread as ForumThread;
use App\Models\Core\Configuration;
use App\Models\User;
use App\Models\User\Character;
use App\Services\Board\ThreadReadService;
use App\Services\PermissionService;
use App\Support\PermissionEntityType;
use App\Support\Seo;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class BoardController extends Controller
{
    private const PAGE_ENTRIES = 20;

    public function __construct(PermissionService $permissionService, private ThreadReadService $reads)
    {
        parent::__construct($permissionService);
    }

    public function index(): View
    {
        return $this->filter();
    }

    public function filterBoard(Board $board, int|string $page = 1): View
    {
        $this->authorize('view', $board);
        $this->setLocation($board);

        return $this->renderForum('board:'.$board->id, $page, $board);
    }

    public function filter(?string $filter = null, int|string $page = 1): View
    {
        return $this->renderForum($filter, $page);
    }

    private function renderForum(?string $filter, int|string $page, ?Board $board = null): View
    {
        if (is_numeric($filter) && (int) $filter > 0) {
            $page = (int) $filter;
            $filter = null;
        }

        $filters = $this->parseFilterString($filter);
        $query = ForumThread::query()
            ->with(['board', 'firstPost.character', 'lastPost.character'])
            ->orderByDesc('last_post_at');

        $this->applyFilters($query, $filters);

        $visibleThreads = $query->get()->filter(fn (ForumThread $thread) => Gate::allows('view', $thread))->values();
        $unreadThreadIds = auth()->check()
            ? $this->reads->unreadThreadIds($visibleThreads, auth()->user())
            : collect();
        $threads = $this->paginateCollection(
            $visibleThreads,
            (int) $page,
            route('board.filter', ['filter' => $filter ?: null])
        );
        abort_if($threads->currentPage() > $threads->lastPage(), 404);

        $boards = Board::with('children.children')
            ->where('parent_id', 0)
            ->orderBy('sort')
            ->orderByRaw('LOWER(name)')
            ->get();
        $boards = $this->visibleBoardTree($boards);
        $firstUnreadPosts = auth()->check()
            ? $threads->getCollection()->mapWithKeys(fn (ForumThread $thread) => [
                $thread->id => $unreadThreadIds->contains($thread->id) ? $this->reads->firstUnreadPost($thread, auth()->user())?->id : null,
            ])
            : collect();
        $currentPage = $threads->currentPage();
        $canonical = $board
            ? Seo::url('board.view', ['board' => $board, 'page' => $currentPage > 1 ? $currentPage : null])
            : ($filter ? null : ($currentPage > 1 ? Seo::url('board.filter', ['filter' => $currentPage]) : Seo::url('board')));

        return view('board.filter', [
            'boardTitle' => $board?->name ?? 'Forum',
            'boardDescription' => $board ? 'Themen und Beiträge aus '.$board->name.' im Forum von Drachenstein.' : Seo::LANDING_PAGES['board'][1],
            'boardCanonical' => $canonical,
            'boards' => $boards,
            'canCreateThread' => auth()->check() && auth()->user()->can('create', ForumThread::class),
            'filter' => $filter,
            'filters' => $filters,
            'hasAdvancedFilters' => (bool) array_filter(array_diff_key($filters, array_flip(['title', 'message']))),
            'filterLookups' => $this->filterLookups($filters),
            'showSettings' => $this->boardShowSettings(),
            'threads' => $threads,
            'firstUnreadPosts' => $firstUnreadPosts,
            'viewedBoards' => $this->viewedBoardIds($boards, $unreadThreadIds),
            'unreadThreadIds' => $unreadThreadIds,
        ]);
    }

    public function changeShow(Board $board, ?int $change = null, int $ajax = 0): Response|RedirectResponse
    {
        if (! auth()->check()) {
            return redirect()->route('board');
        }

        $current = $this->boardShowSettings()->get($board->id, 1);
        $change ??= $current === 0 ? 1 : 0;
        $change = $change === 0 ? 0 : 1;

        Configuration::query()->updateOrCreate([
            'recipient_type' => PermissionEntityType::USER->value,
            'recipient_id' => auth()->id(),
            'subject_type' => PermissionEntityType::BOARD->value,
            'subject_id' => $board->id,
            'setting' => 4,
        ], [
            'value' => $change,
        ]);

        if ($ajax === 1) {
            return response((string) $change);
        }

        return redirect()->back(fallback: route('board'));
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        abort_unless($request->user(), 403);
        $this->reads->markAll($request->user());

        return back()->with('status', 'Alle Themen wurden als gelesen markiert.');
    }

    public function permissions(Request $request, Board $board): View
    {
        $this->authorize('view', $board);

        $board->load([
            'parent',
            'permissionRules.permit',
            'permissionRules.recipient',
        ]);

        $permissionNames = [
            'show' => 'Forum sehen',
            'createboard' => 'Unterforen erstellen',
            'editboard' => 'Unterforen bearbeiten',
            'deleteboard' => 'Unterforen löschen',
            'createthread' => 'Themen erstellen',
            'editthread' => 'Themen bearbeiten',
            'deletethread' => 'Themen löschen',
            'createpost' => 'Beiträge erstellen',
            'editpost' => 'Beiträge bearbeiten',
            'deletepost' => 'Beiträge löschen',
            'createpoll' => 'Umfragen erstellen',
            'votepoll' => 'An Umfragen teilnehmen',
        ];

        return view('board.permissions', [
            'board' => $board,
            'canCreatePermission' => auth()->check() && $this->permissionService->allows('createpermission', $board, $request->user()),
            'effectivePermissions' => collect($permissionNames)
                ->map(fn (string $label, string $permit) => [
                    'permit' => $permit,
                    'label' => $label,
                    'value' => $this->permissionService->check($permit, $board, $request->user()),
                ])
                ->values(),
            'specificPermissions' => $board->permissionRules
                ->sortBy(fn (Permission $permission) => [
                    $permission->recipientName(),
                    $permission->permit?->name ?? '',
                ])
                ->values(),
        ]);
    }

    public function filterRedirect(Request $request): RedirectResponse
    {
        $filter = [];

        if ($request->filled('title')) {
            $filter[] = 'title:'.urlencode($request->string('title'));
        }

        if ($request->filled('message')) {
            $filter[] = 'message:'.urlencode($request->string('message'));
        }

        if (in_array($request->input('scope'), ['subscribed', 'participated'], true)) {
            $filter[] = 'scope:'.$request->input('scope');
        }

        $boards = array_filter((array) $request->input('board', []));

        if ($boards) {
            $filter[] = 'board:'.implode(',', array_map('intval', $boards));
        }

        foreach (['user_first', 'user_contains', 'user_last', 'char_first', 'char_contains', 'char_last'] as $key) {
            $ids = $this->parseIds($request->string($key)->toString());

            if ($ids) {
                $filter[] = $key.':'.implode(',', $ids);
            }
        }

        foreach (['date_first', 'date_last'] as $key) {
            if ($request->filled($key)) {
                $filter[] = $key.':'.urlencode($request->string($key));
            }
        }

        return redirect($filter ? route('board.filter', ['filter' => implode(';', $filter)]) : route('board'));
    }

    public function ajaxGetUsers(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('q'));

        return response()->json(
            User::query()
                ->when($query !== '', function (Builder $users) use ($query) {
                    $users->where('name', 'like', '%'.$query.'%');

                    if (ctype_digit($query)) {
                        $users->orWhereKey((int) $query);
                    }
                })
                ->orderByDesc('post_count')
                ->orderBy('name')
                ->limit(10)
                ->get()
                ->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'avatar' => $user->avatarThumbUrl(),
                ])
        );
    }

    public function ajaxGetCharacters(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('q'));

        return response()->json(
            Character::query()
                ->when($query !== '', function (Builder $characters) use ($query) {
                    $characters->where('name', 'like', '%'.$query.'%');

                    if (ctype_digit($query)) {
                        $characters->orWhereKey((int) $query);
                    }
                })
                ->orderByDesc('post_count')
                ->orderBy('name')
                ->limit(10)
                ->get()
                ->map(fn (Character $character) => [
                    'id' => $character->id,
                    'name' => $character->name,
                    'avatar' => $character->avatarThumbUrl(),
                ])
        );
    }

    private function applyFilters(Builder $query, array $filters): void
    {
        if (($filters['scope'] ?? null) === 'subscribed') {
            abort_unless(auth()->check(), 403);
            $query->whereHas('subscriptions', fn (Builder $subscriptions) => $subscriptions->where('user_id', auth()->id()));
        }

        if (($filters['scope'] ?? null) === 'participated') {
            abort_unless(auth()->check(), 403);
            $query->whereHas('posts', fn (Builder $posts) => $posts->where('user_id', auth()->id()));
        }

        if (($filters['title'] ?? '') !== '') {
            $query->where('name', 'like', '%'.$filters['title'].'%');
        }

        if (($filters['message'] ?? '') !== '') {
            $query->whereHas('posts.elements.message', fn (Builder $messages) => $messages->where('message', 'like', '%'.$filters['message'].'%'));
        }

        if (($filters['board'] ?? []) !== []) {
            $query->whereIn('board_id', $filters['board']);
        }

        if (($filters['user_first'] ?? []) !== []) {
            $query->whereHas('firstPost', fn (Builder $post) => $post->whereIn('user_id', $filters['user_first']));
        }

        if (($filters['user_contains'] ?? []) !== []) {
            $query->whereHas('posts', fn (Builder $post) => $post->whereIn('user_id', $filters['user_contains']));
        }

        if (($filters['user_last'] ?? []) !== []) {
            $query->whereHas('lastPost', fn (Builder $post) => $post->whereIn('user_id', $filters['user_last']));
        }

        if (($filters['char_first'] ?? []) !== []) {
            $query->whereHas('firstPost', fn (Builder $post) => $post->whereIn('character_id', $filters['char_first']));
        }

        if (($filters['char_contains'] ?? []) !== []) {
            $query->whereHas('posts', fn (Builder $post) => $post->whereIn('character_id', $filters['char_contains']));
        }

        if (($filters['char_last'] ?? []) !== []) {
            $query->whereHas('lastPost', fn (Builder $post) => $post->whereIn('character_id', $filters['char_last']));
        }

        if (($filters['date_first'] ?? '') !== '') {
            [$from, $to] = $this->dateFilterRange($filters['date_first']);
            $this->applyDateRange($query, 'first_post_at', $from, $to);
        }

        if (($filters['date_last'] ?? '') !== '') {
            [$from, $to] = $this->dateFilterRange($filters['date_last']);
            $this->applyDateRange($query, 'last_post_at', $from, $to);
        }
    }

    private function parseFilterString(?string $filter): array
    {
        $filters = [
            'scope' => null,
            'title' => null,
            'message' => null,
            'board' => [],
            'user_first' => [],
            'user_contains' => [],
            'user_last' => [],
            'char_first' => [],
            'char_contains' => [],
            'char_last' => [],
            'date_first' => null,
            'date_last' => null,
        ];

        if (! $filter) {
            return $filters;
        }

        foreach (explode(';', $filter) as $part) {
            [$key, $value] = array_pad(explode(':', $part, 2), 2, null);

            if ($key === 'title' || $key === 'message' || $key === 'date_first' || $key === 'date_last') {
                $filters[$key] = urldecode((string) $value);
            }

            if ($key === 'scope' && in_array($value, ['subscribed', 'participated'], true)) {
                $filters['scope'] = $value;
            }

            if ($key === 'board') {
                $filters['board'] = $this->parseIds((string) $value);
            }

            if (in_array($key, ['user_first', 'user_contains', 'user_last', 'char_first', 'char_contains', 'char_last'], true)) {
                $filters[$key] = $this->parseIds((string) $value);
            }
        }

        return $filters;
    }

    private function parseIds(string $value): array
    {
        return collect(explode(',', $value))
            ->map(fn (string $id) => (int) trim($id))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function dateFilterRange(string $filter): array
    {
        if (str_ends_with($filter, 'd')) {
            return [Carbon::now()->subDays((int) substr($filter, 0, -1))->timestamp, null];
        }

        [$from, $to] = array_pad(explode('-', $filter, 2), 2, null);

        try {
            $from = $from ? Carbon::createFromFormat('d.m.Y', trim($from))->startOfDay()->timestamp : null;
            $to = $to ? Carbon::createFromFormat('d.m.Y', trim($to))->endOfDay()->timestamp : null;
        } catch (\Throwable) {
            return [null, null];
        }

        return [$from, $to];
    }

    private function applyDateRange(Builder $query, string $column, ?int $from, ?int $to): void
    {
        if ($from) {
            $query->where($column, '>=', $from);
        }

        if ($to) {
            $query->where($column, '<=', $to);
        }
    }

    private function filterLookups(array $filters): array
    {
        return [
            'users' => User::query()
                ->whereIn('id', array_unique(array_merge($filters['user_first'], $filters['user_contains'], $filters['user_last'])))
                ->get()
                ->keyBy('id')
                ->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'avatar' => $user->avatarThumbUrl(),
                ]),
            'characters' => Character::query()
                ->whereIn('id', array_unique(array_merge($filters['char_first'], $filters['char_contains'], $filters['char_last'])))
                ->get()
                ->keyBy('id')
                ->map(fn (Character $character) => [
                    'id' => $character->id,
                    'name' => $character->name,
                    'avatar' => $character->avatarThumbUrl(),
                ]),
        ];
    }

    private function boardShowSettings()
    {
        if (! auth()->check()) {
            return collect();
        }

        return Configuration::query()
            ->where('recipient_type', PermissionEntityType::USER->value)
            ->where('recipient_id', auth()->id())
            ->where('subject_type', PermissionEntityType::BOARD->value)
            ->where('setting', 4)
            ->pluck('value', 'subject_id');
    }

    private function visibleBoardTree(Collection $boards): Collection
    {
        return $boards
            ->filter(fn (Board $board) => Gate::allows('view', $board))
            ->map(function (Board $board) {
                if ($board->relationLoaded('children')) {
                    $board->setRelation('children', $this->visibleBoardTree($board->children));
                }

                return $board;
            })
            ->values();
    }

    private function viewedBoardIds(Collection $boards, Collection $unreadThreadIds): Collection
    {
        if (! auth()->check()) {
            return collect();
        }

        return $boards->flatMap(function (Board $board) use ($unreadThreadIds) {
            $ids = collect();
            $childIds = $this->viewedBoardIds($board->children, $unreadThreadIds);

            if ($unreadThreadIds->intersect($board->threads()->pluck('id'))->isNotEmpty() || $childIds->isNotEmpty()) {
                $ids->push($board->id);
            }

            return $ids->merge($childIds);
        })->unique()->values();
    }

    private function paginateCollection($items, int $page, string $path): LengthAwarePaginator
    {
        $page = max($page, 1);

        return new LengthAwarePaginator(
            $items->forPage($page, self::PAGE_ENTRIES)->values(),
            $items->count(),
            self::PAGE_ENTRIES,
            $page,
            ['path' => $path]
        );
    }
}
