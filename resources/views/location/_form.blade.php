<x-validation-errors />

@isset($parent)
<p>
    Gehört zu:
    @if ($parent instanceof \App\Models\Territory\Territory)
    {{ $parent->displayName() }}
    @else
    {{ $parent->name }}
    @endif
</p>
@endisset

@isset($parentOptions)
<x-form.field id="parent" label="Gehört zu">
    <select {{ $component->controlAttributes() }} name="parent" required>
        @foreach ($parentOptions as $option)
        <option value="{{ $option['key'] }}" @selected(old('parent', $selectedParent ?? '') === $option['key'])>{{ $option['label'] }}</option>
        @endforeach
    </select>
</x-form.field>
@endisset

<x-form.field id="name" label="Name">
    <input {{ $component->controlAttributes() }} name="name" type="text" value="{{ old('name', $location->name ?? '') }}" required maxlength="255">
</x-form.field>

<x-form.field id="description" label="Beschreibung">
    <textarea {{ $component->controlAttributes() }} name="description">{{ old('description', $location->description ?? '') }}</textarea>
</x-form.field>

<x-form.field id="priority" label="Sortierung">
    <input {{ $component->controlAttributes() }} name="priority" type="number" value="{{ old('priority', $location->priority ?? 0) }}">
</x-form.field>

<x-button type="submit">{{ $submitLabel }}</x-button>
