@props(['name'])

@php
    $companySymbols = ['stock-production', 'stock-reserved', 'stock-sale'];
    $crest = in_array($name, [
        'edit', 'delete', 'quote', 'report', 'ip', 'create', 'subscribe',
        'unsubscribe', 'scene-begin', 'scene-end', 'new', 'move-up', 'move-down',
    ], true);
@endphp
@if(in_array($name, $companySymbols, true))
<svg {{ $attributes->merge(['aria-hidden' => 'true']) }}><use href="{{ asset('css/img/company_icons.svg') }}#icon-{{ substr($name, 6) }}"></use></svg>
@else
<span {{ $attributes->class($crest ? ['option', $name] : ['fa', 'fa-'.$name])->merge(['aria-hidden' => 'true']) }}></span>
@endif
