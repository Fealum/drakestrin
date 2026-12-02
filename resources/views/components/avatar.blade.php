@props([
    'subject' => null,
    'initial' => null,
    'size' => 'list',
    'alt' => null,
    'title' => null,
])

@php
    $isFull = $size === 'full';
    if ($subject) {
        $url = $isFull && method_exists($subject, 'avatarUrl')
            ? $subject->avatarUrl()
            : $subject->avatarThumbUrl();
    } else {
        $initial = strtolower((string) $initial);
        $letter = preg_match('/^[a-z]$/D', $initial) ? $initial : '_';
        $url = \Illuminate\Support\Facades\Storage::disk('public')->url('character-avatars/'.($isFull ? '' : 'thumb/').'i/'.$letter.'.jpg');
    }
    $alt ??= $subject->name ?? '';
    $title ??= null;
@endphp

<img
    src="{{ $url }}"
    alt="{{ $alt }}"
    @if($title) title="{{ $title }}" @endif
    {{ $attributes
        ->class(['avatar', 'avatar-'.$size])
    }}
>
