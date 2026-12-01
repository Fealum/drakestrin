@props([
    'icon',
    'label',
    'href' => null,
    'type' => 'button',
])

@if($href !== null)
<a {{ $attributes->class(['icon-action'])->merge(['href' => $href, 'title' => $label, 'aria-label' => $label]) }}><x-icon :name="$icon" /><span class="icon-action-label">{{ $label }}</span></a>
@else
<x-button :type="$type" variant="plain" {{ $attributes->class(['icon-action'])->merge(['title' => $label, 'aria-label' => $label]) }}><x-icon :name="$icon" /><span class="icon-action-label">{{ $label }}</span></x-button>
@endif
