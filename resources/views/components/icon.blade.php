@props(['name'])

@php
    $crest = in_array($name, [
        'edit', 'delete', 'quote', 'report', 'ip', 'create', 'subscribe',
        'unsubscribe', 'scene-begin', 'scene-end', 'new', 'move-up', 'move-down',
    ], true);
@endphp
<span {{ $attributes->class($crest ? ['option', $name] : ['fa', 'fa-'.$name])->merge(['aria-hidden' => 'true']) }}></span>
