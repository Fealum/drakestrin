@php($status = app(\App\Services\Economy\WorkerStatusService::class)->task($task))
@php($compactRecipe = $compactRecipe ?? false)
@php($showTaskStatus = !$compactRecipe || $status->label !== 'Feierabend')
@if ($compactRecipe)
    @include('company._task-recipe', ['task' => $task])
@endif
@if ($showTaskStatus || $status->completesAt || $status->stopping)
<p>
@unless ($compactRecipe)
    {{ $task->labour?->name }} &mdash;
@endunless
@if ($showTaskStatus)
    @if ($compactRecipe && in_array($status->label, ['Im Streik', 'Wartet auf Material', 'Ort fehlt'], true))
    <strong class="company-worker-alert">{{ $status->label }}</strong>
    @else
    {{ $status->label }}
    @endif
@endif
@if ($status->completesAt)
    @if ($showTaskStatus)&middot; fertig am @else Fertig am @endif <x-datetime :time="\Carbon\Carbon::createFromTimestamp($status->completesAt)" />
@endif
@if ($status->stopping)
    @if ($showTaskStatus || $status->completesAt)&middot; wird @else Wird @endif nach diesem Durchgang beendet
@endif
</p>
@endif
@unless ($compactRecipe)
<details>
    <summary>Auftrag</summary>
    <p>{{ $task->instances }} Durchgänge gleichzeitig;
        @if ($task->quantity === -1) fortlaufend.
        @else noch {{ $task->quantity }} Durchgänge. @endif
    </p>
    @foreach (['input_items' => 'Material', 'tool_items' => 'Gebundene Werkzeuge', 'output_items' => 'Erzeugnisse'] as $field => $label)
    @if ($task->{$field})
    <p>{{ $label }}:
        @foreach ($task->{$field} as $item)
        {{ $item['quantity'] }} {{ $item['name'] }}@unless($loop->last), @endunless
        @endforeach
    </p>
    @endif
    @endforeach
</details>
@if ($status->label === 'Feierabend' && $status->nextStartAt)
<p>Nächster Arbeitsbeginn: <x-datetime :time="\Carbon\Carbon::createFromTimestamp($status->nextStartAt)" /></p>
@endif
@endunless
@if ($task->paused_at)
<p>Pausiert seit: <x-datetime :time="$task->paused_at" />.
    Wegen Streik pausiert. Die Arbeit wird nach der Lohnauszahlung fortgesetzt.</p>
@endif
@if ($status->shortages)
<ul>
@foreach ($status->shortages as $shortage)
    <li>Es fehlen {{ $shortage['quantity'] }} {{ $shortage['name'] }}.</li>
@endforeach
</ul>
@endif
