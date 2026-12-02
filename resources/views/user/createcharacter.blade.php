<x-main-layout title="Neuen Charakter erstellen" css="character_form">
    <p>Volk, Herkunft und Tätigkeit kannst Du jetzt wählen oder später ergänzen.</p>
    <form name="createcharacter" action="{{ route('user.create_character', $user) }}" method="post">
        @csrf
        <fieldset>
            <legend><label for="name">Wie heißt Dein Charakter?</label></legend>
            <input type="text" name="name" id="name" maxlength="85" value="{{ old('name') }}" required>
            @error('name') <span class="small">{{ $message }}</span> @enderror
        </fieldset>
        @include('user._character-background', ['showOptionalLabels' => true])
        <fieldset>
            <legend><label for="work">Amt oder Beruf <small>(freiwillig)</small></label></legend>
            @include('user._character-work')
        </fieldset>
        <p><input type="submit" value="Neuen Charakter erstellen" name="submit"></p>
    </form>
</x-main-layout>
