<?php

namespace App\View\Components;

use App\Services\Notifications\UnreadStatus;
use App\Support\Seo;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class MainLayout extends Component
{
    public $title;
    public $altTitle;
    public int $banner;
    public $css;
    public $noBreadcrumbs;
    public string $seoTitle;
    public ?string $description;
    public ?string $canonical;

    /**
     * Create a new component instance.
     */
    public function __construct(
        $title = null,
        $altTitle = null,
        $css = null,
        $noBreadcrumbs = false,
        ?string $seoTitle = null,
        ?string $description = null,
        ?string $canonical = null,
        ?LengthAwarePaginator $paginator = null,
    ) {
        $this->title = $title ?? 'Startseite';
        $this->altTitle = $altTitle ?? $this->title;
        $this->banner = random_int(1, 6);
        $this->css = $css;
        $this->noBreadcrumbs = $noBreadcrumbs ?? false;
        $route = request()->route()?->getName();
        $landing = Seo::LANDING_PAGES[$route] ?? null;
        $page = $paginator?->currentPage() ?? 1;
        $pageSuffix = $page > 1 && $page <= $paginator->lastPage() ? ' – Seite '.$page : '';
        $landingTitle = $pageSuffix === '' ? ($landing[0] ?? null) : null;
        $this->seoTitle = $seoTitle ?? $landingTitle ?? $this->title.$pageSuffix.' | '.config('app.name');
        $this->description = $description ?? $landing[1] ?? null;
        $this->canonical = $canonical ?? ($landing ? Seo::url($route) : null);
    }

    /**
     * Get the view / contents that represent the component.
     */
    public function render(): View|Closure|string
    {
        $user = request()->user();

        return view('components.main-layout', [
            'unreadStatus' => $user ? app(UnreadStatus::class)->forUser($user) : null,
        ]);
    }
}
