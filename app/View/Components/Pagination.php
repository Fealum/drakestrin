<?php

namespace App\View\Components;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class Pagination extends Component
{
    public function __construct(
        public LengthAwarePaginator $paginator,
        public string $label,
        private ?string $baseUrl = null,
        private ?string $firstPageUrl = null,
    ) {}

    /** @return list<int|null> Page numbers and gaps in their display order. */
    public function pageNumbers(): array
    {
        $lastPage = $this->paginator->lastPage();
        if ($lastPage <= 7) {
            return range(1, $lastPage);
        }

        $start = max(2, min($this->paginator->currentPage() - 1, $lastPage - 3));
        $items = [];
        $previous = 0;

        foreach ([1, ...range($start, $start + 2), $lastPage] as $page) {
            $gap = $page - $previous;
            if ($gap > 1) {
                $items[] = $gap === 2 ? $previous + 1 : null;
            }
            $items[] = $page;
            $previous = $page;
        }

        return $items;
    }

    public function pageUrl(int $page): string
    {
        if ($this->baseUrl === null) {
            return $this->paginator->url($page);
        }

        return $page === 1 ? ($this->firstPageUrl ?? $this->baseUrl) : $this->baseUrl.'/'.$page;
    }

    public function render(): View
    {
        return view('components.pagination');
    }
}
