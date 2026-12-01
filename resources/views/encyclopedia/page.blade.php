<x-main-layout :title="$page->title" css="encyclopedia_view">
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
    {!! $page->textFormatted !!}
    @if (count($page->children) > 0)
    <h3>Unterseiten</h3>
    <x-encyclopedia.subpages :pages="$page->children"/>
    @endif
</x-main-layout>
