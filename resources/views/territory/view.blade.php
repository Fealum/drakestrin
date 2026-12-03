@php
    $title = $territory->type === '1' ? 'Atlas' : $territory->displayName();
@endphp

<x-main-layout :title="$title" css="territory_view"
    :description="$territory->id === \App\Models\Territory\Territory::EMPIRE_ID ? \App\Support\Seo::LANDING_PAGES['territory'][1] : 'Erkunde '.$title.' mit ihren Orten und Gebieten im Atlas des Kaiserreichs Drachenstein.'"
    :canonical="$territory->id === \App\Models\Territory\Territory::EMPIRE_ID ? \App\Support\Seo::url('territory') : \App\Support\Seo::url('territory.view', $territory)">
    @if ($hasMapData)
        @push('scripts')
            <script defer src="{{ asset('js/d3.v4.min.js') }}"></script>
            <script defer src="{{ asset('js/territory-map.js') }}"></script>
        @endpush
        <figure id="territory_map" class="territory-map" data-territory-map="{{ json_encode([
            'territoriesUrl' => route('territory.children_geojson', $territory),
            'territoryDataUrl' => route('territory.settlements_geojson', $territory),
            'landUrl' => route('territory.land_geojson'),
            'territoryUrl' => route('territory.view', ['territory' => '__territory__']),
            'imageBaseUrl' => asset('images/territory'),
            'capitalId' => $territory->capital_id,
        ]) }}" hidden>
            <figcaption class="visually-hidden" id="territory-map-title">Karte von {{ $territory->name }}</figcaption>
            <div data-map-graphic></div>
            <div class="map-tooltip" data-map-tooltip aria-hidden="true"></div>
            <svg class="map-definitions" width="0" height="0" aria-hidden="true">
                <filter id="umrisse" color-interpolation-filters="sRGB">
                    <feMorphology in="SourceGraphic" radius="5" operator="erode" result="result2" />
                    <feComposite in="result2" in2="SourceGraphic" operator="xor" />
                </filter>
            </svg>
        </figure>
    @endif

    @if ($territory->children->isNotEmpty())
        <ol id="territory_children" class="territory-links" aria-label="Gebiete" role="list">
            @include('territory._children', ['territories' => $territory->children])
        </ol>
    @endif

    <div class="territory-summary">
        <img src="{{ asset('images/territory/'.$territory->id.'.png') }}" alt="Wappen von {{ $territory->name }}">
        <dl id="territory_info">
            @if ($territory->ruler)
                <div id="territory_info_ruler">
                    <dt>{{ $territory->rulerTitle() }}:</dt>
                    <dd><a href="{{ route('user.character', $territory->ruler) }}">{{ $territory->ruler->name }}</a></dd>
                </div>
            @endif
            <div><dt>Größe:</dt> <dd>{{ number_format($territory->area / 1000000, 2, ',', '.') }} km&sup2;</dd></div>
            <div><dt>Einwohner:</dt> <dd>{{ number_format($territory->population, 0, ',', '.') }}</dd></div>
            @if ($territory->populationDensity() !== null)
                <div><dt>Bevölkerungsdichte:</dt> <dd>{{ number_format($territory->populationDensity(), 2, ',', '.') }} EW/km&sup2;</dd></div>
            @endif
            @if ($territory->capital)
                <div><dt>Hauptstadt:</dt> <dd>{{ $territory->capital->name }} ({{ number_format($territory->capital->population, 0, ',', '.') }} Einwohner)</dd></div>
            @endif
        </dl>
    </div>

    @if ($territory->locations->isNotEmpty())
    <h2 class="section-heading">Orte</h2>
    <ol class="territory-places">
        @include('location._children', ['locations' => $territory->locations])
    </ol>
    @endif

    @can('create', [\App\Models\Territory\Location::class, $territory])
    <p><a href="{{ route('location.create', ['parentType' => 'territory', 'parentId' => $territory->id]) }}">Ort erstellen</a></p>
    @endcan
</x-main-layout>
