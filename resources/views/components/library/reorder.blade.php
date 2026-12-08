@use('App\Support\PublicAsset')

@props(['pages'])

@if ($pages->count() > 1 && auth()->user() && $pages->contains(fn ($page) => auth()->user()->can('update', $page)))
    @pushOnce('styles')
        <link rel="stylesheet" href="{{ PublicAsset::url('css/library_order.css') }}">
    @endPushOnce

    <details class="library-order" @if (request()->boolean('reihenfolge')) open @endif>
        <summary>Reihenfolge ändern</summary>
        <ol class="library-order-list">
            @foreach ($pages as $entry)
                @php($previous = $pages->get($loop->index - 1))
                @php($next = $pages->get($loop->index + 1))
                <li id="reihenfolge-{{ $entry->id }}" tabindex="-1">
                    <div class="library-order-row">
                        <span>{{ $entry->name }}</span>
                        @can('update', $entry)
                            <form action="{{ route('library.reorder', $entry) }}" method="post">
                                @csrf
                                @method('PATCH')
                                <x-icon-action type="submit" icon="move-up" :label="'»'.$entry->name.'« nach oben verschieben'"
                                    name="before" :value="$previous?->id" :disabled="$previous === null" />
                                <x-icon-action type="submit" icon="move-down" :label="'»'.$entry->name.'« nach unten verschieben'"
                                    name="after" :value="$next?->id" :disabled="$next === null" />
                            </form>
                        @endcan
                    </div>
                </li>
            @endforeach
        </ol>
    </details>
@endif
