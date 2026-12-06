<x-main-layout :title="'Seite »'.$page->name.'« löschen'">
    <p>Bist Du Dir sicher, dass Du diese Seite löschen möchtest?</p>
    <form name="deleteEncyclopedia" action="{{ route('encyclopedia.delete', $page) }}" method="post">
        @csrf
        <x-confirmation-actions :cancel-href="route('encyclopedia.view', $page)" label="Seite löschen" name="submit" value="Seite löschen" />
    </form>
</x-main-layout>
