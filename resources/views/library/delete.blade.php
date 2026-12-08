<x-main-layout :title="'Seite »'.$page->name.'« löschen'">
    <x-validation-errors />
    @if ($hasChildren)
        <p>Verschiebe oder lösche zuerst die Unterseiten.</p>
        <a href="{{ $page->libraryUrl() }}">Zurück zur Seite</a>
    @else
        <p>Bist Du Dir sicher, dass Du diese Seite löschen möchtest?</p>
        <form name="deleteLibraryPage" action="{{ route('library.destroy', $page) }}" method="post">
            @csrf
            @method('DELETE')
            <x-confirmation-actions :cancel-href="$page->libraryUrl()" label="Seite löschen" name="submit" value="Seite löschen" />
        </form>
    @endif
</x-main-layout>
