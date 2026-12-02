<ol class="site-history" role="list">
@forelse ($entries->chunkWhile(fn ($entry, $key, $chunk) => $entry->groupKey !== null && $entry->groupKey === $chunk->last()->groupKey) as $group)
    @php($entry = $group->first())
    <li>
        <details>
        <summary>
            <small>
                @if ($entry->details['story_known'] ?? false)Spielzeit: @endif
                <x-datetime :time="\Carbon\Carbon::createFromTimestamp($entry->effectiveAt)" />
            </small>
            <span aria-hidden="true"> · </span>
            <strong>{{ $entry->label }}</strong>
            @if ($group->count() > 1) <small> · {{ $group->count() }} Durchgänge</small> @endif
        </summary>
        @foreach ($group as $detail)
            @if ($group->count() > 1)
            <p><x-datetime :time="\Carbon\Carbon::createFromTimestamp($detail->effectiveAt)" /></p>
            @endif
            @if ($detail->type === 'production')
                <p>{{ $detail->details['worker'] }} · {{ $detail->details['task'] }}</p>
                <p>Beginn: <x-datetime :time="\Carbon\Carbon::createFromTimestamp($detail->details['started_at'])" />.</p>
                @foreach (['inputs' => 'Verbraucht', 'outputs' => 'Hergestellt'] as $field => $label)
                <p>{{ $label }}:
                @foreach ($detail->details[$field] as $item)
                {{ $item['quantity'] }} {{ $item['name'] }}@unless($loop->last), @endunless
                @endforeach</p>
                @endforeach
            @elseif ($detail->type === 'transfer')
                <p>{{ $detail->details['sender'] }} &rarr; {{ $detail->details['recipient'] }}</p>
                @foreach ($detail->details['items'] as $item)
                <p>{{ $item['name'] }}@if($item['quantity'] !== null) ({{ $item['quantity'] }})@endif</p>
                @endforeach
                @if ($detail->postId && $detail->threadId)
                    <a href="{{ route('post.view', $detail->postId) }}">Beitrag</a>
                @endif
            @else
                @if (isset($detail->details['other_site']))
                <p>Anderer Standort: {{ $detail->details['other_site'] }}</p>
                @if ($detail->details['items'])
                <ul>
                    @foreach ($detail->details['items'] as $item)
                    <li>{{ $item['name'] }}@if($item['quantity'] !== null) ({{ $item['quantity'] }})@endif</li>
                    @endforeach
                </ul>
                @else
                <p>Ohne Fracht</p>
                @endif
                @endif
                @if (isset($detail->details['task']))<p>{{ $detail->details['task'] }}</p>@endif
                @if (isset($detail->details['amount']))<p>{{ \App\Support\Currency::format($detail->details['amount']) }}</p>@endif
                @if (isset($detail->details['allocations']))
                <ul>@foreach ($detail->details['allocations'] as $allocation)
                    <li>{{ $allocation['worker'] }}: {{ \App\Support\Currency::format($allocation['amount']) }} · {{ $allocation['periods'] }} Lohnperioden</li>
                @endforeach</ul>
                @endif
                @if (isset($detail->details['effective_date']))
                <p>Ab {{ $detail->details['effective_date'] }}: Arbeitsbeginn {{ $detail->details['start_hour'] }}:00.</p>
                @endif
                @if (isset($detail->details['changes']))
                <ul>@foreach ($detail->details['changes'] as $change)
                    <li>{{ $change['name'] }} · {{ $change['quantity'] }}:
                    {{ $change['from'] }} &rarr; {{ $change['to'] }}</li>
                @endforeach</ul>
                @endif
            @endif
        @endforeach
        </details>
    </li>
@empty
    <li>Noch keine Einträge vorhanden.</li>
@endforelse
</ol>
