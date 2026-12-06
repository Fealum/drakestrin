<x-main-layout :title="'Unterseite zu »'.$page->name.'« anlegen'" css="encyclopedia_view">
    <form class="form-fields" name="createEncyclopedia" action="{{ route('encyclopedia.create', $page) }}" method="post">
        @csrf
        <x-validation-errors />
        <x-textinput formname="createEncyclopedia" inputname="name" displayname="Seitentitel (kurz)" :value="old('name')" :required="true"/>
        <x-textinput formname="createEncyclopedia" inputname="title" displayname="Seitentitel (lang)" :value="old('title')" :required="true"/>
        <x-textinput formname="createEncyclopedia" inputname="sort" displayname="Sortierungsrang" type="number" :value="old('sort')"/>
        <x-form.field id="text" label="Seitentext">
            <textarea {{ $component->controlAttributes() }} name="text">{{ old('text') }}</textarea>
        </x-form.field>
        <x-button type="submit" name="submit" value="Neue Seite erstellen">Neue Seite erstellen</x-button>
    </form>
</x-main-layout>
