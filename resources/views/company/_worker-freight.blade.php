@php($stock = $site->inventory->filter(fn ($row) => $row->item && $row->isAvailableForHandover()))
<section class="company-freight" aria-labelledby="worker-freight">
    <h3 id="worker-freight">Frachtfahrten</h3>
    @if ($dispatchWorker->isOnStrikeAt())
    <p>Wegen Streik kann keine Fahrt begonnen werden.</p>
    @elseif ($dispatchWorker->activeLabours->isNotEmpty())
    <p>Eine Frachtfahrt ist erst nach Abschluss der laufenden Arbeit möglich.</p>
    @elseif (! $site->location_id || $destinations->isEmpty())
    <p>Für eine Frachtfahrt braucht dieser Betrieb zwei Standorte mit festgelegten Orten.</p>
    @elseif ($stock->isEmpty())
    <p>Keine Waren zum Verladen.</p>
    @else
    @include('company._freight-dispatch')
    @endif
</section>
