<x-main-layout title="Willkommen in Drachenstein!" :no-breadcrumbs="true">
    <p>Dein Benutzerkonto ist eingerichtet. Du kannst jetzt Deinen ersten Charakter anlegen.</p>
    <p class="entry-actions">
        @if ($canCreateCharacter)
            <a class="button button--primary" href="{{ route('user.create_character', auth()->user()) }}">Ersten Charakter erstellen</a>
        @endif
        <a href="{{ route('board') }}">Zum Forum</a>
    </p>
</x-main-layout>
