@use('App\Support\PublicAsset')

<x-main-layout title="Bibliothek" css="library">
    @can('create', \App\Models\Library\Page::class)
        <x-slot:headingActions>
            <a class="button" href="{{ route('library.book.create') }}">Buch anlegen</a>
        </x-slot:headingActions>
    @endcan

    @php($books = $tree->visibleChildren(null))
    @if ($books->isEmpty())
        <p>Die Bibliothek enthält derzeit keine Bücher.</p>
    @else
        <x-library.reorder :pages="$books" />
        <ul class="library-books" role="list">
            @foreach ($books as $book)
                <li>
                    <a href="{{ $book->libraryUrl() }}">
                        <span class="library-book-image" aria-hidden="true">
                            <x-library.page-image :page="$book" width="48" height="48">
                                <img src="{{ PublicAsset::url('css/img/logo_sm.png') }}" alt="" width="32" height="32">
                            </x-library.page-image>
                        </span>
                        <span class="library-book-label">
                            {{ $book->name }}
                            @unless ($tree->isPublished($book))
                                <small class="library-draft">Entwurf</small>
                            @endunless
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</x-main-layout>
