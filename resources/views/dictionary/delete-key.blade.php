<x-main-layout :title="'Verknüpfung zwischen »'.$key->fromWord->word.'« und »'.$key->toWord->word.'« löschen'">
    <p>Bist Du Dir sicher, dass Du diese Verknüpfung löschen möchtest?</p>
    <form name="deletekey" action="{{ route('dictionary.delete_key', $key) }}" method="post">
        @csrf
        <input type="hidden" name="delete" value="1" />
        <x-confirmation-actions :cancel-href="route('dictionary.view', $key->fromWord)" label="Verknüpfung löschen" name="submit" value="Eintrag löschen" />
    </form>
</x-main-layout>
