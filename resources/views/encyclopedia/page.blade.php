@php($articleHtml = $page->textFormatted)
<x-main-layout :title="$page->title" css="encyclopedia_view"
    :description="\App\Support\Seo::descriptionFromHtml($articleHtml, $page->name.' im Kompendium zu Drachenstein.')"
    :canonical="\App\Support\Seo::url('encyclopedia.view', $page)">
    <p>
    @permission('createEncyclopedia', $page)
    <x-icon-action icon="create" label="Unterseite erstellen" :href="route('encyclopedia.create', $page)" />
    @endpermission
    @permission('editEncyclopedia', $page, auth()->user())
    <x-icon-action icon="edit" label="bearbeiten" :href="route('encyclopedia.edit', $page)" />
    @endpermission
    @permission('deleteEncyclopedia', $page, auth()->user())
    <x-icon-action icon="delete" label="löschen" :href="route('encyclopedia.delete', $page)" />
    @endpermission
    </p>
    {!! $articleHtml !!}
    @if (count($page->children) > 0)
    <h3>Unterseiten</h3>
    <x-encyclopedia.subpages :pages="$page->children"/>
    @endif
</x-main-layout>
