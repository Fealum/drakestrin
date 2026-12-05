@if ($paginator->lastPage() > 1)
    @php($current = $paginator->currentPage())
    @php($last = $paginator->lastPage())
    <nav class="pagination" aria-label="{{ $label }}">
        <ul role="list">
            @if ($current > 1)
                <li>
                    <a href="{{ $pageUrl(min($current - 1, $last)) }}" rel="prev">
                        <x-icon name="chevron-left" /><span class="visually-hidden">Zurück zur vorherigen Seite</span>
                    </a>
                </li>
            @endif

            @foreach ($pageNumbers() as $page)
                @if ($page === null)
                    <li><span aria-hidden="true">…</span><span class="visually-hidden">Übersprungene Seiten</span></li>
                @elseif ($page === $current)
                    <li><a href="{{ $pageUrl($page) }}" aria-label="Seite {{ $page }}" aria-current="page">{{ $page }}</a></li>
                @else
                    <li><a href="{{ $pageUrl($page) }}" aria-label="Seite {{ $page }}">{{ $page }}</a></li>
                @endif
            @endforeach

            @if ($current < $last)
                <li>
                    <a href="{{ $pageUrl($current + 1) }}" rel="next">
                        <x-icon name="chevron-right" /><span class="visually-hidden">Weiter zur nächsten Seite</span>
                    </a>
                </li>
            @endif
        </ul>
    </nav>
@endif
