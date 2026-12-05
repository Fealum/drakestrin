@if ($transfers->isNotEmpty())
<h3>{{ $heading ?? 'Transaktionen' }}</h3>
<ol class="transfer-ledger">
    @foreach ($transfers as $transfer)
    <li>
        <p>
            @if ($transfer->reversal_of_transfer_id)
            <strong>Rückabwicklung:</strong>
            @endif
            @include('transfer._participant-name', ['participant' => $transfer->sender])
            &rarr;
            @foreach ($transfer->items as $transferItem)
                @if ($transferItem->item)
                {{ $transferItem->item->name }}@if($transferItem->item->stackable) ({{ $transferItem->item->makeunitary($transferItem->stack) }})@endif
                @else
                Unbekannter Gegenstand
                @endif
                @unless($loop->last), @endunless
            @endforeach
            &rarr;
            @include('transfer._participant-name', ['participant' => $transfer->recipient])
            @if ($transfer->reversal)
            <small>rückgängig gemacht</small>
            @endif
        </p>
        <small>
            @if ($transfer->actor)
            <span>Ausgeführt von <a href="{{ route('user.character', $transfer->actor) }}">{{ $transfer->actor->name }}</a></span>
            @endif
            @if ($transfer->story_at !== null)
            <span>Spielzeit: <x-datetime :time="\Illuminate\Support\Carbon::createFromTimestamp($transfer->story_at)" /></span>
            @endif
            @if ($transfer->post)
            <a href="{{ route('post.view', $transfer->post) }}">Beitrag</a>
            @endif
            @if ($transfer->scene?->location)
            <a href="{{ route('location.view', $transfer->scene->location) }}">{{ $transfer->scene->location->name }}</a>
            @endif
        </small>
    </li>
    @endforeach
</ol>
<x-pagination :paginator="$transfers" label="Transaktionsseiten" />
@endif
