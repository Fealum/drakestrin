@php($articleHtml = $page->textFormatted)
<x-main-layout :title="$page->title" css="encyclopedia_view"
    :description="\App\Support\Seo::descriptionFromHtml($articleHtml, $page->name.' im Kompendium zu Drachenstein.')"
    :canonical="\App\Support\Seo::url('encyclopedia.view', $page)">
    <x-slot:headingActions class="heading-actions-below">
        @permission('createEncyclopedia', $page)
        <x-icon-action icon="create" label="Unterseite erstellen" :href="route('encyclopedia.create', $page)" />
        @endpermission
        @permission('editEncyclopedia', $page, auth()->user())
        <x-icon-action icon="edit" label="bearbeiten" :href="route('encyclopedia.edit', $page)" />
        @endpermission
        @permission('deleteEncyclopedia', $page, auth()->user())
        <x-icon-action icon="delete" label="löschen" :href="route('encyclopedia.delete', $page)" />
        @endpermission
    </x-slot:headingActions>

    <article class="encyclopedia-article" aria-labelledby="page-title">
        {!! $articleHtml !!}
    </article>
    @if (count($page->children) > 0)
    <nav class="encyclopedia-subpages" aria-labelledby="subpages-heading">
    <h2 id="subpages-heading">Unterseiten</h2>
    <x-encyclopedia.subpages :pages="$page->children"/>
    </nav>
    @endif
</x-main-layout>
