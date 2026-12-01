<?php

namespace App\View\Components;

use App\Support\Seo;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class MainLayout extends Component
{
    public $title;
    public $altTitle;
    public $headerImg;
    public $notice;
    public $css;
    public $moreCss;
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
        $notice = null,
        $css = null,
        $moreCss = null,
        $noBreadcrumbs = false,
        ?string $seoTitle = null,
        ?string $description = null,
        ?string $canonical = null,
    ) {
        $this->title = $title ?? 'Startseite';
        $this->altTitle = $altTitle ?? $this->title;
        $this->headerImg = rand(1, 6);
        $this->notice = $notice ?? [];
        $this->css = $css ?? '_';
        $this->moreCss = $moreCss ?? '';
        $this->noBreadcrumbs = $noBreadcrumbs ?? false;
        $route = request()->route()?->getName();
        $landing = Seo::LANDING_PAGES[$route] ?? null;
        $this->seoTitle = $seoTitle ?? $landing[0] ?? $this->title.' | '.config('app.name');
        $this->description = $description ?? $landing[1] ?? null;
        $this->canonical = $canonical ?? ($landing ? Seo::url($route) : null);
    }

    /**
     * Get the view / contents that represent the component.
     */
    public function render(): View|Closure|string
    {
        return view('components.main-layout');
    }
}
