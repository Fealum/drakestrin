@use('App\Support\PublicAsset')

<x-main-layout :title="$page ? 'Unterseite zu »'.$page->name.'« anlegen' : 'Buch anlegen'" css="library_page">
    @push('feature-scripts')
        <script defer src="{{ PublicAsset::url('js/library-slug.js') }}"></script>
    @endpush

    <form class="form-fields" name="createLibraryPage" action="{{ $page ? route('library.store', $page) : route('library.book.store') }}" method="post"
        data-slug-suggestion-url="{{ route('library.slug.suggest', absolute: false) }}">
        @csrf
        <x-validation-errors />
        <x-textinput formname="createLibraryPage" inputname="name" displayname="Seitentitel (kurz)" :value="old('name')" :required="true" :maxlength="255"/>
        @include('library._slug', ['slug' => $suggestedSlug, 'hint' => 'Der Vorschlag basiert auf dem Kurztitel. Du kannst einen eigenen URL-Namen eingeben oder das Feld für die automatische Vergabe leer lassen.'])
        <x-textinput formname="createLibraryPage" inputname="title" displayname="Seitentitel (lang)" :value="old('title')" :required="true"/>
        <x-form.field id="text" label="Seitentext">
            <textarea {{ $component->controlAttributes() }} name="text">{{ old('text') }}</textarea>
        </x-form.field>
        <x-button type="submit">{{ $page ? 'Neue Seite erstellen' : 'Buch anlegen' }}</x-button>
    </form>
</x-main-layout>
