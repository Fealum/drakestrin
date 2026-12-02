<x-main-layout :title="$worker->name" css="company_view">
    <ol>
        @if ($worker->company)
        <li>Betrieb: <a href="{{ route('company.view', $worker->company) }}">{{ $worker->company->name }}</a></li>
        @endif
        @if ($worker->site)
        <li>Standort: {{ $worker->site->name }}</li>
        @endif
        @if ($freightAway)
        <li><a href="{{ route('company.view', $worker->company).'#site-'.$worker->company_site_id }}">Auf Frachtfahrt</a></li>
        @endif
        @if ($canFire)
        <li><form action="{{ route('company.fire', $worker) }}" method="post">@csrf<x-button type="submit">entlassen</x-button></form></li>
        @endif
        <li>
            <p>
                Eingestellt am <x-datetime :time="$worker->hired" />;
                Lohn bezahlt bis <x-datetime :time="$worker->paid" />
                @if ($worker->salaryStatus())
                &mdash; {{ $worker->salaryStatus() }}
                @endif
            </p>
        </li>
        @if ((int) $worker->type === 5 && $worker->company && $worker->site)
        <li><form action="{{ route('company.pay', ['company' => $worker->company, 'site' => $worker->site]) }}" method="post">@csrf<x-button type="submit">Löhne auszahlen</x-button></form></li>
        @elseif ($worker->activeLabours->isNotEmpty())
            @foreach ($worker->activeLabours as $activeLabour)
            @php($labour = $activeLabour->labour)
            @if ($labour)
            <li>
                <b>@if ($activeLabour->instances > 1){{ $activeLabour->instances }} mal @endif{{ $labour->name }}@if ($activeLabour->nextinsta != 0) (danach {{ $activeLabour->nextinsta }} Durchgänge gleichzeitig)@endif</b><br>
                @include('company._task-status', ['task' => $activeLabour])
                Anzahl:
                @if ($activeLabour->quantity === -1)
                &infin;
                @else
                Noch {{ $activeLabour->quantity === 0 ? 'dieses' : $activeLabour->quantity }} Mal.
                @endif
                <br>
                Zuweisung:
                @if ($activeLabour->prodas === \App\Support\InventoryStockState::PRODUCTION->value)
                Produktionsgut
                @elseif ($activeLabour->prodas === \App\Support\InventoryStockState::RESERVED->value)
                Vorbehaltsgut
                @else
                Verkaufsgut zum Preis von {{ \App\Support\Currency::format($activeLabour->prodas) }}
                @endif.
                @if ($activeLabour->pause_reason === \App\Support\ProductionPauseReason::STRIKE)
                <br>Wegen Streik pausiert. Die Arbeit wird nach der Lohnauszahlung fortgesetzt.
                @elseif ($activeLabour->stop_requested_at)
                <br>Wird nach diesem Durchgang beendet.
                @elseif (!$activeLabour->currentRun)
                <br>Wartet auf Rohstoffe.
                @endif
                @if ($canStopLabour && !$activeLabour->stop_requested_at)
                <form action="{{ route('company.stop_labour', $activeLabour) }}" method="post">
                    @csrf
                    <x-button type="submit">Arbeit beenden</x-button>
                </form>
                @endif
            </li>
            @endif
            @endforeach
        @endif
    </ol>

    @if ($canDispatchFreight && ! $freightAway)
    @include('company._worker-freight', [
        'company' => $worker->company,
        'site' => $worker->site,
        'destinations' => $freightDestinations,
        'dispatchWorker' => $worker,
    ])
    @endif

    @include('company._production-history', ['runs' => $worker->productionRuns])

    @if ($canAssignLabour && $workload < 1)
    <h3>Arbeit zuweisen</h3>
    @if ($errors->any())
    <div class="notice notice_error">
        <p>Die Arbeit konnte nicht zugewiesen werden:</p>
        <ul>
            @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif
    @if ($labours->isNotEmpty())
    <form name="assignlabour" action="{{ route('company.assign_labour', $worker) }}" method="post">
        @csrf
        <ul>
            @foreach ($labours as $labour)
            <li>
                <input name="labour" value="{{ $labour->id }}" id="labour-{{ $labour->id }}" type="radio" @checked($loop->first)>
                <label for="labour-{{ $labour->id }}">
                    <p>{{ $labour->name }}</p>
                    <p>(Dauert {{ $labour->duration }} Arbeitssekunden, maximal {{ max(1, (int) floor((1 - $workload) * $labour->workload)) }} Durchgänge gleichzeitig.)</p>
                    @if ($labour->components->isNotEmpty())
                    <p>
                        @foreach ($labour->components->where('type', 0) as $component)
                            @include('company._component-item', ['component' => $component])
                        @endforeach
                        @if ($labour->components->where('type', 1)->isNotEmpty())
                        &larr;
                        @endif
                        @foreach ($labour->components->where('type', 1) as $component)
                            @include('company._component-item', ['component' => $component])
                        @endforeach
                        @if ($labour->components->where('type', 2)->isNotEmpty())
                        &rarr;
                        @endif
                        @foreach ($labour->components->where('type', 2) as $component)
                            @include('company._component-item', ['component' => $component])
                        @endforeach
                    </p>
                    @endif
                </label>
            </li>
            @endforeach
        </ul>
        <p>
            Wie häufig soll diese Tätigkeit durchgeführt werden?<br>
            <label><input type="radio" name="quantity" value="0" checked> <input type="text" name="quantity_count" value="1"> Mal.</label><br>
            <label><input type="radio" name="quantity" value="-1"> Bis sie abgebrochen wird.</label>
        </p>
        <p>Wie viele Durchgänge sollen gleichzeitig ausgeführt werden?<br>
            <input type="number" name="instances" min="1" value="1"> Durchgänge gleichzeitig.
        </p>
        <p>Als was soll das Produkt erschaffen werden?<br>
            <label><input type="radio" name="prodas" value="{{ \App\Support\InventoryStockState::PRODUCTION->value }}" checked> Produktionsgut.</label><br>
            <label><input type="radio" name="prodas" value="{{ \App\Support\InventoryStockState::RESERVED->value }}"> Vorbehaltsgut.</label><br>
            <label for="prodas-sale"><input id="prodas-sale" type="radio" name="prodas" value="0"> Verkaufsgut zum Preis von</label>
            <x-currency-input name="prodas_value" old-key="prodas_value" :value="0" />.
        </p>
        <input type="hidden" name="assignlabour" value="1">
        <input type="submit" value="Zuweisen">
    </form>
    @else
    <p>Für diesen Arbeiter stehen derzeit keine Tätigkeiten zur Verfügung.</p>
    @endif
    @endif
</x-main-layout>
