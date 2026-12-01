@php
    $jobName = $task->labour?->name ?? 'Auftrag';
    $components = $task->labour?->components ?? collect();
    $artwork = $components->pluck('item.img', 'item_id');
    $recipe = collect(['input_items' => 0, 'tool_items' => 1, 'output_items' => 2])
        ->map(fn ($type, $field) => $task->{$field} ?? $components->where('type', $type)->map(fn ($component) => [
            'item_id' => $component->item_id,
            'name' => $component->item?->name,
            'quantity' => $component->quantity * $task->instances,
        ])->all());
    $hasItems = $recipe->contains(fn ($items) => $items !== []);
@endphp
<details class="company-task-recipe">
    <summary>
        @if ($hasItems)
        <span class="icon-action-label">{{ $jobName }}</span>
        <span class="company-recipe-flow" aria-hidden="true">
            @include('company._recipe-items', ['items' => $recipe['input_items'], 'artwork' => $artwork])
            @if ($recipe['tool_items'] || ($recipe['input_items'] && $recipe['output_items']))
            <span class="company-recipe-process">
                @include('company._recipe-items', ['items' => $recipe['tool_items'], 'artwork' => $artwork])
                <span>&rarr;</span>
            </span>
            @endif
            @include('company._recipe-items', ['items' => $recipe['output_items'], 'artwork' => $artwork])
        </span>
        @else
        {{ $jobName }}
        @endif
    </summary>
    @if ($hasItems)<p><strong>{{ $jobName }}</strong></p>@endif
    <p>{{ $task->instances }} Durchgänge gleichzeitig;
        @if ($task->quantity === -1) fortlaufend.
        @else noch {{ $task->quantity }} Durchgänge. @endif
    </p>
    @foreach (['input_items' => 'Material', 'tool_items' => 'Werkzeuge', 'output_items' => 'Erzeugnisse'] as $field => $label)
    @if ($recipe[$field])
    <p>{{ $label }}:
        @foreach ($recipe[$field] as $item)
        {{ $item['quantity'] }} {{ $item['name'] ?: 'Unbekannter Gegenstand' }}@unless($loop->last), @endunless
        @endforeach
    </p>
    @endif
    @endforeach
</details>
