<?php

namespace App\Data\Library;

use App\Models\Library\Page;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Database\Eloquent\Collection;

final class PageTree
{
    private Collection $children;

    private Collection $bySlug;

    private array $published = [];

    private array $visible = [];

    public function __construct(private Collection $pages, Gate $gate)
    {
        $this->children = $pages->groupBy('page_id');
        $this->bySlug = $pages->keyBy('slug');

        $minimum = (int) config('library.minimum_text_length');

        foreach ($this->childrenOf(null) as $book) {
            $this->evaluate($book, $gate, $minimum, true);
        }
    }

    public function find(int $id): ?Page
    {
        return $this->pages->get($id);
    }

    public function canonicalPage(string $book, ?string $article): ?Page
    {
        $page = $this->bySlug->get($article ?? $book);

        return $page?->book() && $page->libraryParameters() === ['book' => $book, 'article' => $article]
            ? $page
            : null;
    }

    public function publishedPages(): Collection
    {
        return $this->pages->filter($this->isPublished(...));
    }

    public function publishedDescendants(string $rootSlug): Collection
    {
        $root = $this->bySlug->get($rootSlug);
        $descendants = new Collection;
        if ($root === null || ! $this->isPublished($root)) {
            return $descendants;
        }

        $pending = [$root];
        while ($pending !== []) {
            foreach ($this->childrenOf(array_pop($pending)) as $child) {
                if ($this->isPublished($child)) {
                    $descendants->push($child);
                    $pending[] = $child;
                }
            }
        }

        return $descendants;
    }

    public function isPublished(Page $page): bool
    {
        return isset($this->published[$page->id]);
    }

    public function isVisible(Page $page): bool
    {
        return isset($this->visible[$page->id]);
    }

    public function visibleChildren(?Page $page): Collection
    {
        return $this->childrenOf($page)->filter($this->isVisible(...))->values();
    }

    private function childrenOf(?Page $page): Collection
    {
        return $this->children->get($page?->id ?? 0) ?? new Collection;
    }

    private function evaluate(Page $page, Gate $gate, int $minimum, bool $activePath): void
    {
        if ($gate->denies('view', $page)) {
            return;
        }

        $activePath = $activePath && (bool) $page->activated;
        $published = $activePath && $page->hasPublicationText($minimum);
        $visibleChild = false;

        foreach ($this->childrenOf($page) as $child) {
            $this->evaluate($child, $gate, $minimum, $activePath);
            $published = $published || $this->isPublished($child);
            $visibleChild = $visibleChild || $this->isVisible($child);
        }

        if ($published) {
            $this->published[$page->id] = true;
        }

        if ($published || $visibleChild || $gate->allows('update', $page)) {
            $this->visible[$page->id] = true;
        }
    }
}
