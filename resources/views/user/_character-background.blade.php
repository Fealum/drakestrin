@php($outsideRealm = \App\Models\User\Character::ORIGIN_OUTSIDE_REALM)
@php($savedOrigin = ($character->origin_outside_realm ?? false) ? $outsideRealm : ($character->origin_territory_id ?? null))

<fieldset>
    <legend>Volk @if ($showOptionalLabels ?? false)<small>(freiwillig)</small>@endif</legend>
    @include('user._character-background-picker', [
        'name' => 'people_key',
        'choices' => $people,
        'selected' => old('people_key', $character->people_key ?? null),
        'prompt' => 'Wähle ein Volk, um seine Beschreibung zu lesen.',
    ])
</fieldset>

<fieldset>
    <legend>Herkunft @if ($showOptionalLabels ?? false)<small>(freiwillig)</small>@endif</legend>
    @include('user._character-background-picker', [
        'name' => 'origin_territory_id',
        'choices' => $provinces->union([$outsideRealm => config('character_backgrounds.outside_realm')]),
        'selected' => old('origin_territory_id', $savedOrigin),
        'prompt' => 'Wähle eine Herkunft, um ihre Beschreibung zu lesen.',
    ])
    <p>
        <label for="location">Genauerer Herkunftsort</label>
        <input type="text" name="location" id="location" maxlength="250" value="{{ old('location', $character->location ?? '') }}">
        @error('location') <span class="notice notice_error">{{ $message }}</span> @enderror
    </p>
</fieldset>
