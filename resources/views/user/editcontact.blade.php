<x-main-layout title="Kontaktmöglichkeit bearbeiten">
    <form class="form-fields" name="editusercontact" action="{{ route('user.edit_contact', $contact) }}" method="post">
        @csrf
        @include('user._contact-form-fields', ['contact' => $contact, 'protocols' => $protocols])
        <x-button type="submit" name="submit" value="Kontaktmöglichkeit bearbeiten">Kontaktmöglichkeit bearbeiten</x-button>
    </form>
</x-main-layout>
