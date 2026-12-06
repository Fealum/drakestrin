@props(['cancelHref', 'label', 'icon' => null])

<div class="entry-actions">
    <a href="{{ $cancelHref }}" class="button">Abbrechen</a>
    <x-button type="submit" :icon="$icon" {{ $attributes }}>{{ $label }}</x-button>
</div>
