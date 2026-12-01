@props(['character', 'linked' => true])

@if ($linked && $character)
<a href="{{ route('user.character', $character) }}" {{ $attributes->class(['character-link']) }}>
    <x-avatar :subject="$character" size="list" alt="" loading="lazy" />
    <span>{{ $character->name }}</span>
</a>
@else
<span {{ $attributes->class(['character-link']) }}>
    @if ($character)<x-avatar :subject="$character" size="list" alt="" loading="lazy" />@endif
    <span>{{ $character?->name ?? 'Unbekannter Charakter' }}</span>
</span>
@endif
