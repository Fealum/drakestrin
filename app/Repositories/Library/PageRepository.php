<?php

namespace App\Repositories\Library;

use App\Data\Library\PageData;
use App\Data\Library\PageTree;
use App\Models\Library\Page;
use App\Models\User;
use App\Support\LibrarySlug;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PageRepository
{
    private const SLUG_REDIRECTS = 'encyclopedia_slug_redirects';

    private const PATH_REDIRECTS = 'encyclopedia_path_redirects';

    public function tree(?User $viewer): PageTree
    {
        $pages = Page::query()->inDisplayOrder()->get()->keyBy('id');
        $this->linkParents($pages);

        return new PageTree($pages, Gate::forUser($viewer));
    }

    public function findByPath(PageTree $tree, string $book, ?string $article): ?Page
    {
        $page = $tree->canonicalPage($book, $article);
        if ($page) {
            return $page;
        }

        $id = DB::table(self::PATH_REDIRECTS)
            ->where('book_slug', $book)
            ->where('article_slug', $article ?? '')
            ->value('page_id');

        return $id === null ? null : $tree->find((int) $id);
    }

    public function suggestSlug(string $name): string
    {
        return LibrarySlug::available(LibrarySlug::fromName($name), function (string $slug): bool {
            return Page::query()->where('slug', $slug)->exists()
                || DB::table(self::SLUG_REDIRECTS)->where('slug', $slug)->exists();
        });
    }

    public function create(PageData $data, User $author): Page
    {
        while (true) {
            $slug = $data->slug ?? $this->suggestSlug($data->name);

            try {
                return DB::transaction(function () use ($data, $author, $slug): Page {
                    $this->lockHierarchy();
                    if ($data->parentId !== 0) {
                        Page::query()->findOrFail($data->parentId);
                    }

                    $page = new Page($data->attributes() + [
                        'user_id' => $author->id,
                        'activated' => 1,
                        'sort' => $data->sort ?? $this->appendPosition($data->parentId),
                    ]);
                    $this->saveWithSlug($page, $slug);

                    return $page;
                }, 3);
            } catch (ValidationException $exception) {
                if ($data->slug !== null) {
                    throw $exception;
                }
            }
        }
    }

    public function update(Page $page, PageData $data): Page
    {
        // An unchanged value from the form must not undo a concurrent slug change.
        $requestedSlug = $data->slug === $page->slug ? null : $data->slug;

        return DB::transaction(function () use ($page, $data, $requestedSlug): Page {
            $nodes = $this->lockHierarchy();
            $current = Page::query()->findOrFail($page->id);

            if (! $this->canMoveUnder($current, $data->parentId, $nodes)) {
                throw ValidationException::withMessages([
                    'parent' => 'Wähle eine gültige übergeordnete Seite außerhalb der eigenen Unterseiten.',
                ]);
            }

            $previousSlug = $current->slug;
            $slug = $requestedSlug ?? $previousSlug;
            $parentChanged = $data->parentId !== (int) $current->page_id;
            $pathsBefore = [];
            if ($slug !== $previousSlug || $parentChanged) {
                $pathsBefore = $this->paths($nodes);
            }

            $current->fill($data->attributes());
            $current->sort = $data->sort ?? ($parentChanged ? $this->appendPosition($data->parentId) : $current->sort);
            if ($slug === $previousSlug) {
                $current->save();
            } else {
                $this->saveWithSlug($current, $slug);
                if ($data->keepRedirect) {
                    DB::table(self::SLUG_REDIRECTS)->insert(['slug' => $previousSlug, 'page_id' => $current->id]);
                }
            }

            if ($pathsBefore !== []) {
                $node = $nodes->get($current->id);
                $node->slug = $current->slug;
                $node->page_id = $current->page_id;
                $node->setRelation('parent', $nodes->get($current->page_id));
                $this->updatePathRedirects($pathsBefore, $this->paths($nodes), $data->keepRedirect);
            }

            return $current;
        }, 3);
    }

    public function reorder(Page $page, User $editor, int $neighborId, bool $before): ?Page
    {
        return DB::transaction(function () use ($page, $editor, $neighborId, $before): ?Page {
            $this->lockHierarchy();
            $tree = $this->tree($editor);
            $current = $tree->find($page->id);
            abort_unless($current && $tree->isVisible($current), 404);

            $parent = $current->parent;
            $visible = $tree->visibleChildren($parent)->modelKeys();
            $index = array_search($current->id, $visible, true);
            $neighbor = $visible[$index + ($before ? -1 : 1)] ?? null;

            if ($neighbor === $neighborId) {
                $siblings = $this->siblings((int) $current->page_id)->get(['id', 'sort'])->keyBy('id');
                $order = array_values($siblings->modelKeys());
                array_splice($order, array_search($current->id, $order, true), 1);
                $target = array_search($neighborId, $order, true);
                array_splice($order, $target + ($before ? 0 : 1), 0, [$current->id]);
                $this->saveOrder($siblings, $order);
            }

            return $parent;
        }, 3);
    }

    private function siblings(int $parentId): Builder
    {
        return Page::query()->where('page_id', $parentId)->inDisplayOrder();
    }

    private function appendPosition(int $parentId): int
    {
        $siblings = $this->siblings($parentId);
        $lastRank = (int) ($siblings->max('sort') ?? -1);
        if ($lastRank < 2147483647) {
            return $lastRank + 1;
        }

        $pages = $siblings->get(['id', 'sort'])->keyBy('id');
        $this->saveOrder($pages, array_values($pages->modelKeys()));

        return $pages->count();
    }

    private function saveOrder(Collection $pages, array $order): void
    {
        foreach ($order as $sort => $id) {
            $page = $pages->get($id);
            if ((int) $page->sort !== $sort) {
                $page->update(['sort' => $sort]);
            }
        }
    }

    public function delete(Page $page): void
    {
        DB::transaction(function () use ($page): void {
            $nodes = $this->lockHierarchy();
            if ($nodes->contains('page_id', $page->id)) {
                throw ValidationException::withMessages([
                    'page' => 'Verschiebe oder lösche zuerst die Unterseiten.',
                ]);
            }

            $page->delete();
        }, 3);
    }

    private function saveWithSlug(Page $page, string $slug): void
    {
        $page->slug = $slug;

        try {
            $page->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['slug' => 'Dieser URL-Name ist bereits vergeben.']);
        }

        if (DB::table(self::SLUG_REDIRECTS)->where('slug', $slug)->lockForUpdate()->first(['slug'])) {
            throw ValidationException::withMessages(['slug' => 'Dieser URL-Name wird bereits für eine Weiterleitung verwendet.']);
        }
    }

    public function canMoveUnder(Page $page, int $parentId, ?Collection $nodes = null): bool
    {
        $visited = [$page->id => true];

        while ($parentId !== 0) {
            if (isset($visited[$parentId])) {
                return false;
            }
            $visited[$parentId] = true;

            $ancestorId = $nodes === null
                ? Page::query()->whereKey($parentId)->value('page_id')
                : $nodes->get($parentId)?->page_id;

            if ($ancestorId === null) {
                return false;
            }
            $parentId = (int) $ancestorId;
        }

        return true;
    }

    private function lockHierarchy(): Collection
    {
        // Serialize changes to ancestry while collecting old paths and checking for cycles.
        $nodes = Page::query()->orderBy('id')->lockForUpdate()->get(['id', 'page_id', 'slug'])->keyBy('id');
        $this->linkParents($nodes);

        return $nodes;
    }

    private function linkParents(Collection $pages): void
    {
        foreach ($pages as $page) {
            $page->setRelation('parent', $pages->get($page->page_id));
        }
    }

    private function paths(Collection $nodes): array
    {
        $paths = [];
        foreach ($nodes as $node) {
            if ($node->book()) {
                $paths[$node->id] = $node->libraryParameters();
            }
        }

        return $paths;
    }

    private function updatePathRedirects(array $before, array $after, bool $keepRedirect): void
    {
        $redirects = [];
        foreach ($before as $id => $path) {
            if ($path !== ($after[$id] ?? null)) {
                $redirects[] = [
                    'book_slug' => $path['book'],
                    'article_slug' => $path['article'] ?? '',
                    'page_id' => $id,
                ];
            }
        }

        if ($redirects === []) {
            return;
        }

        if ($keepRedirect) {
            DB::table(self::PATH_REDIRECTS)->upsert($redirects, ['book_slug', 'article_slug'], ['page_id']);

            return;
        }

        // A return to a previous address can leave an older redirect under that same path.
        foreach (collect($redirects)->groupBy('book_slug') as $book => $paths) {
            DB::table(self::PATH_REDIRECTS)->where('book_slug', $book)
                ->whereIn('article_slug', $paths->pluck('article_slug'))
                ->delete();
        }
    }
}
