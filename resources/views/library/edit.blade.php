<x-main-layout :title="'Seite »'.$page->name.'« bearbeiten'" css="library_page">
    <form class="form-fields" name="editLibraryPage" action="{{ route('library.update', $page) }}" method="post">
        @csrf
        @method('PATCH')
        <x-validation-errors />
        <x-textinput formname="editLibraryPage" inputname="name" displayname="Seitentitel (kurz)" :value="old('name', $page->name)" :required="true"/>
        @include('library._slug', ['slug' => $page->slug, 'hint' => 'Der URL-Name ist Teil der Seitenadresse.'])
        <input type="hidden" name="keep_redirect" value="0">
        <x-form.field id="keep_redirect" label="Von der bisherigen Adresse weiterleiten"
            hint="Gilt, wenn sich die Adresse durch den URL-Namen oder den Wechsel in ein anderes Buch ändert.">
            <input {{ $component->controlAttributes() }} type="checkbox" name="keep_redirect" value="1" @checked(old('keep_redirect', true))>
        </x-form.field>
        <x-textinput formname="editLibraryPage" inputname="title" displayname="Seitentitel (lang)" :value="old('title', $page->title)" :required="true"/>
        <x-form.field id="parent" label="Übergeordnete Seite">
            <select {{ $component->controlAttributes() }} name="parent">
                <option value="0" @selected((int) old('parent', $page->page_id) === 0)>Bibliothek (eigenes Buch)</option>
                <x-library.selectpages :pages="$tree->visibleChildren(null)" :tree="$tree" :level="0" :obj="$page"/>
            </select>
        </x-form.field>
        <x-form.field id="text" label="Seitentext">
            <textarea {{ $component->controlAttributes() }} name="text">{{ old('text', $page->text) }}</textarea>
        </x-form.field>
        <x-button type="submit" name="submit" value="Seite bearbeiten">Seite bearbeiten</x-button>
    </form>
</x-main-layout>
