@if ($breadcrumbs->isNotEmpty())
    @if (request()->routeIs('library.view'))
        @include('breadcrumbs::json-ld')
    @endif
    <nav id="breadcrumbs" aria-label="Brotkrumennavigation">
        <ol class="breadcrumb" role="list">
            @foreach ($breadcrumbs as $breadcrumb)
                <li class="breadcrumb-item" @if ($loop->last) aria-current="page" @endif>
                    @if (!$loop->first)<span class="breadcrumb-divider" aria-hidden="true">/</span>@endif
                    @if (!$loop->last && $breadcrumb->url)
                        <a href="{{ $breadcrumb->url }}">{{ $breadcrumb->title }}</a>
                    @else
                        {{ $breadcrumb->title }}
                    @endif
                </li>
            @endforeach
        </ol>
    </nav>
@endif
