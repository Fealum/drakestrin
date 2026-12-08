@use('App\Support\PublicAsset')
@use('Illuminate\Support\Arr')

@props(['page'])

@php
    $name = 'encyclopedia/thumb-'.$page->id;
    $path = Arr::first([
        'img/'.$name.'.svg',
        'img/'.$name.'.jpg',
        'images/'.$name.'.svg',
        'images/'.$name.'.jpg',
    ], fn (string $candidate) => is_file(public_path($candidate)));
@endphp

@if ($path !== null)
    <img {{ $attributes->merge(['src' => PublicAsset::url($path), 'alt' => '', 'loading' => 'lazy']) }}>
@else
    {{ $slot }}
@endif
