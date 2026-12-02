@php($trips = $site->openFreight)
@php($destinations = $company->sites->whereNotNull('location_id')->where('id', '!=', $site->id))
@php($carriers = $site->workers->where('type', \App\Models\Economy\CompanyWorker::CARRIER_TYPE))
@php($available = $carriers->filter(fn ($worker) => ! $worker->freight_away && ! $worker->isOnStrikeAt() && $worker->activeLabours->isEmpty()))
@php($stock = $site->inventory->filter(fn ($row) => $row->item && $row->isAvailableForHandover()))
@if ($trips->isNotEmpty() || ($site->location_id && $destinations->isNotEmpty() && $carriers->isNotEmpty()))
<section class="company-freight" aria-labelledby="freight-{{ $site->id }}">
    <h4 id="freight-{{ $site->id }}" class="company-ruled-heading">Frachtfahrten</h4>
    @if ($trips->isNotEmpty())
    <ul>
        @foreach ($trips as $trip)
        @php($leg = $trip->currentLeg)
        <li>
            <strong>{{ $trip->worker_name }}</strong> · {{ $leg->origin->name }} &rarr; {{ $leg->destination->name }}
            @if ($trip->status === \App\Support\FreightTripStatus::WAITING)
                · Wartet auf Rückfracht
                @if ((int) $leg->destination_site_id === $site->id)
                @php($formId = 'freight-return-'.$trip->id)
                <details @if(old('_freight_form') === $formId) open @endif>
                    <summary>Rückfahrt vorbereiten</summary>
                    <form method="post" action="{{ route('company.freight.return', [$company, $site, $trip]) }}">
                        @csrf
                        <input type="hidden" name="_freight_form" value="{{ $formId }}">
                        @include('company._freight-cargo')
                        <x-button type="submit">Heimfahrt beginnen</x-button>
                    </form>
                </details>
                @endif
            @else
                · Ankunft <x-datetime :time="\Carbon\Carbon::createFromTimestamp($leg->due_at)" />
            @endif
        </li>
        @endforeach
    </ul>
    @endif
    @if ($site->location_id && $destinations->isNotEmpty() && $carriers->isNotEmpty())
        @if ($available->isEmpty())
        <p>Derzeit ist keine Fuhrperson verfügbar.</p>
        @elseif ($stock->isEmpty())
        <p>Keine Waren zum Verladen.</p>
        @else
        @include('company._freight-dispatch')
        @endif
    @endif
</section>
@endif
