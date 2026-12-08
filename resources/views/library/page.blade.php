@use('App\Support\Seo')

@php($articleHtml = $page->textFormatted)
@php($children = $tree->visibleChildren($page))
<x-main-layout :title="$page->title" :css="$page->isBook() ? 'library_contents' : 'library_page'"
    :description="Seo::descriptionFromHtml($articleHtml, $page->name.' in der Bibliothek zu Drachenstein.')"
    :canonical="Seo::url('library.view', $page->libraryParameters())">
    <x-slot:headingActions>
        @can('create', \App\Models\Library\Page::class)
            <x-icon-action icon="create" label="Unterseite erstellen" :href="route('library.create', $page)" />
        @endcan
        @can('update', $page)
            <x-icon-action icon="edit" label="Bearbeiten" :href="route('library.edit', $page)" />
        @endcan
        @can('delete', $page)
            <x-icon-action icon="delete" label="Löschen" :href="route('library.delete', $page)" />
        @endcan
    </x-slot:headingActions>

    @if ($draft)
        <p class="notice">Entwurf</p>
    @endif

    @if ($articleHtml !== '')
        <article class="library-article" aria-labelledby="page-title">
            {!! $articleHtml !!}
        </article>
    @endif

    @if ($children->isNotEmpty())
        <x-library.reorder :pages="$children" />
        <nav class="library-subpages" aria-labelledby="subpages-heading">
            <h2 id="subpages-heading">{{ $page->isBook() ? 'Inhaltsverzeichnis' : 'Unterseiten' }}</h2>
            <x-library.subpages :pages="$children" :tree="$tree" :sections="$page->isBook()" :parts="$page->slug === 'kompendium'" />
        </nav>
    @endif
</x-main-layout>
