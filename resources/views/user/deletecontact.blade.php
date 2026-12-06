<x-main-layout title="Kontaktmöglichkeit löschen">
    <p>Bist Du Dir sicher, dass Du die &raquo;{{ $contact->protocol?->name }}&laquo;-Kontaktmöglichkeit &raquo;{{ $contact->contact }}&laquo; löschen möchtest?</p>
    <form name="deletecontact" action="{{ route('user.delete_contact', $contact) }}" method="post">
        @csrf
        <input type="hidden" name="delete" value="1">
        <x-confirmation-actions :cancel-href="route('user.view', $contact->user_id)" label="Kontaktmöglichkeit löschen" name="submit" value="Kontaktmöglichkeit löschen" />
    </form>
</x-main-layout>
