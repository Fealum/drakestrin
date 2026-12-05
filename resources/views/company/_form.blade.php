<x-validation-errors />

<x-form.field id="name" label="Name">
    <input {{ $component->controlAttributes() }} name="name" type="text" maxlength="255" required value="{{ old('name', $company->name ?? '') }}">
</x-form.field>

@unless ($company->exists)
<x-form.field id="owner_character_id" label="Eigentümer">
    <select {{ $component->controlAttributes() }} name="owner_character_id" required>
        @foreach ($characters as $character)
        <option value="{{ $character->id }}" @selected(old('owner_character_id') == $character->id)>{{ $character->name }}</option>
        @endforeach
    </select>
</x-form.field>
@endunless

@php($sectorLocked = $company->exists && ! ($canChangeSector ?? true))
<x-form.field id="sector" label="Wirtschaftszweig"
    :hint="$sectorLocked ? 'Der Wirtschaftszweig ist nach Einstellung von Beschäftigten oder Beginn der Produktion festgelegt.' : null">
    @if ($sectorLocked)
    <input type="hidden" name="sector" value="{{ $company->type }}">
    @endif
    <select {{ $component->controlAttributes() }}
        @if ($sectorLocked) disabled @else name="sector" required @endif
    >
        @foreach ($sectors as $sector)
        <option value="{{ $sector->value }}" @selected((int) ($sectorLocked ? $company->type : old('sector', $company->type ?? 1)) === $sector->value)>{{ $sector->label() }}</option>
        @endforeach
    </select>
</x-form.field>

@unless ($company->exists)
<fieldset class="company-location-choice">
    <legend>Standort</legend>
    <label>
        <input type="radio" name="location_mode" value="existing" @checked(old('location_mode', 'existing') === 'existing')>
        Bestehenden Ort wählen
    </label>
    <x-form.field id="location_id" label="Ort" class="company-location-option company-location-existing">
        <select {{ $component->controlAttributes() }} name="location_id">
            @foreach ($locations as $location)
            <option value="{{ $location['id'] }}" @selected((int) old('location_id') === (int) $location['id'])>{{ $location['label'] }}</option>
            @endforeach
        </select>
    </x-form.field>
    @if ($fautheien->isNotEmpty())
    <label>
        <input type="radio" name="location_mode" value="new" @checked(old('location_mode') === 'new')>
        Neuen Ort für den Betrieb erstellen
    </label>
    <x-form.field id="fauthei_id" label="Fauthei" class="company-location-option company-location-new" hint="Der neue Ort erhält den Namen des Betriebs.">
        <select {{ $component->controlAttributes() }} name="fauthei_id">
            @foreach ($fautheien as $fauthei)
            <option value="{{ $fauthei->id }}" @selected((int) old('fauthei_id') === (int) $fauthei->id)>{{ $fauthei->displayName() }}</option>
            @endforeach
        </select>
    </x-form.field>
    @endif
</fieldset>
@endunless

<x-form.field id="description" label="Beschreibung">
    <textarea {{ $component->controlAttributes() }} name="description" maxlength="65535">{{ old('description', $company->description ?? '') }}</textarea>
</x-form.field>

<x-button type="submit">{{ $submitLabel }}</x-button>
