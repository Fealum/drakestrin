<x-main-layout :title="'Seite »'.$page->name.'« bearbeiten'" css="encyclopedia_view">
    <form class="form-fields" name="editEncyclopedia" action="{{ route('encyclopedia.edit', $page) }}" method="post">
        @csrf
        <x-validation-errors />
        <x-textinput formname="editEncyclopedia" inputname="name" displayname="Seitentitel (kurz)" :value="old('name', $page->name)" :required="true"/>
        <x-textinput formname="editEncyclopedia" inputname="title" displayname="Seitentitel (lang)" :value="old('title', $page->title)" :required="true"/>
        <x-textinput formname="editEncyclopedia" inputname="sort" displayname="Sortierungsrang" type="number" :value="old('sort', $page->sort)"/>
        <x-form.field id="parent" label="Übergeordnete Seite">
            <select {{ $component->controlAttributes() }} name="parent">
                <option value="0" @selected((int) old('parent', $page->page_id) === 0)>(keine)</option>
                <x-encyclopedia.selectpages :pages="$allPages" :level="0" :obj="$page"/>
            </select>
        </x-form.field>
        <x-form.field id="text" label="Seitentext">
            <textarea {{ $component->controlAttributes() }} name="text">{{ old('text', $page->text) }}</textarea>
        </x-form.field>
        <x-button type="submit" name="submit" value="Seite bearbeiten">Seite bearbeiten</x-button>
    </form>
</x-main-layout>
