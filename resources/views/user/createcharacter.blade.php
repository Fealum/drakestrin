<x-main-layout title="Neuen Charakter erstellen" css="character_form">
    <p>Volk, Herkunft und Tätigkeit kannst Du jetzt wählen oder später ergänzen.</p>
    <form class="form-fields" name="createcharacter" action="{{ route('user.create_character', $user) }}" method="post">
        @csrf
        <x-validation-errors />
        <x-form.field id="name" label="Wie heißt Dein Charakter?">
            <input {{ $component->controlAttributes() }} type="text" name="name" maxlength="85" value="{{ old('name') }}" required>
        </x-form.field>
        @include('user._character-background', ['showOptionalLabels' => true])
        @include('user._character-work')
        <x-button type="submit" name="submit" value="Neuen Charakter erstellen">Neuen Charakter erstellen</x-button>
    </form>
</x-main-layout>
