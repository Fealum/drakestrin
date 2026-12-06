<x-main-layout title="Neue Kontaktmöglichkeit erstellen">
    <form class="form-fields" name="createusercontact" action="{{ route('user.create_contact', $user) }}" method="post">
        @csrf
        @include('user._contact-form-fields', ['contact' => null, 'protocols' => $protocols])
        <x-button type="submit" name="submit" value="Neue Kontaktmöglichkeit erstellen">Neue Kontaktmöglichkeit erstellen</x-button>
    </form>
</x-main-layout>
