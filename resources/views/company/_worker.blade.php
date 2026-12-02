<li>
    @if ($canManageWorkers)
    <a class="character-link" href="{{ route('company.worker', $worker) }}">
    @else
    <span class="character-link">
    @endif
        <img src="{{ asset('images/company-worker/'.$worker->type.'.png') }}" alt="" loading="lazy">
        <span>{{ $worker->name }}</span>
    @if ($canManageWorkers)
    </a>
    @else
    </span>
    @endif
    @if ($canManageWorkers && ! $worker->freight_away && $worker->activeLabours->isEmpty())
    <x-icon-dialog id="worker-{{ $worker->id }}-dismiss" icon="delete" label="Entlassen" :danger="true">
        <form action="{{ route('company.fire', $worker) }}" method="post">
            @csrf
            <p>{{ $worker->name }} entlassen?</p>
            <x-button type="submit">Entlassen</x-button>
        </form>
    </x-icon-dialog>
    @endif
    @if ($canManageWorkers)
    @php($paidDate = $worker->paid?->copy()->setTimezone(config('app.timezone')))
    @php($salaryStatus = $worker->salaryStatus())
    <small>
        @if ($paidDate)
        Lohn bezahlt bis <time datetime="{{ $paidDate->toDateString() }}">{{ $paidDate->format('d.m.Y') }}</time>
        @else
        Lohn noch nicht bezahlt
        @endif
        @if ($salaryStatus)
        · @if ($salaryStatus === 'überfällig' || $worker->isOnStrikeAt())<strong class="company-worker-alert">{{ $salaryStatus }}</strong>@else{{ $salaryStatus }}@endif
        @endif
    </small>
    @if ($worker->freight_away)
        <p>Auf Frachtfahrt</p>
    @elseif ($worker->activeLabours->isNotEmpty())
        @foreach ($worker->activeLabours as $activeLabour)
        @include('company._task-status', ['task' => $activeLabour, 'compactRecipe' => true])
        @endforeach
    @elseif ((int) $worker->type < 4)
        <p>Ohne Auftrag</p>
    @endif
    @endif
</li>
