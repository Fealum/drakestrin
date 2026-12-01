@props([
    'type' => 'button',
    'variant' => 'secondary',
    'icon' => null,
])

<button type="{{ $type }}" {{ $attributes->class([
    'button' => $variant !== 'plain',
    'button--primary' => $variant === 'primary',
]) }}>@if($icon)<x-icon :name="$icon" /> @endif{{ $slot }}</button>
