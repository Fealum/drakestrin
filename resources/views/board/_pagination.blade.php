@props(['paginator', 'baseUrl', 'borders' => 3, 'firstPageUrl' => null, 'label' => 'Seiten'])

@if ($paginator->lastPage() > 1)
<nav class="pagination" aria-label="{{ $label }}">
    @for ($page = 1; $page <= $paginator->lastPage(); $page++)
        @php
            $isBorderPage = $page <= $borders || $page > $paginator->lastPage() - $borders;
            $isNearCurrentPage = $page > $paginator->currentPage() - $borders && $page < $paginator->currentPage() + $borders;
            $shouldRenderEllipsis = ($page > $borders && $page === $paginator->currentPage() - $borders)
                || ($page === $paginator->currentPage() + $borders && $page < $paginator->lastPage() - $borders);
            $url = $page === 1 ? ($firstPageUrl ?? $baseUrl) : $baseUrl.'/'.$page;
        @endphp

        @if ($isBorderPage || $isNearCurrentPage)
            @if ($page === $paginator->currentPage())
            <em aria-current="page">{{ $page }}</em>
            @else
            <a href="{{ $url }}">{{ $page }}</a>
            @endif
        @elseif ($shouldRenderEllipsis)
            &hellip;
        @endif
    @endfor
</nav>
@endif
