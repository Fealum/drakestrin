<x-main-layout :title="$location->name . ' löschen'">
    <x-validation-errors />

    <p>Soll der Ort &raquo;{{ $location->name }}&laquo; wirklich gelöscht werden?</p>

    @if ($location->children->isNotEmpty())
    <p>Dieser Ort enthält Unterorte und kann nicht gelöscht werden.</p>
    @endif

    @if ($location->inventory->isNotEmpty())
    <p>Dieser Ort enthält Inventar und kann nicht gelöscht werden.</p>
    @endif

    <form action="{{ route('location.delete', $location) }}" method="post">
        @csrf
        <x-confirmation-actions :cancel-href="route('location.view', $location)" label="Ort löschen" :disabled="$location->children->isNotEmpty() || $location->inventory->isNotEmpty()" />
    </form>
</x-main-layout>
