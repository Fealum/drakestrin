<x-main-layout title="Registrieren" :no-breadcrumbs="true">
    <h3>Zweiter Schritt</h3>
    <p>Deine Email-Adresse <em>{{ $email }}</em> wurde bestätigt! Wähle nun einen Nutzernamen und ein Passwort.</p>
    <form class="form-fields" name="register" action="{{ route('register.registration', ['email' => $email, 'key' => $key]) }}" method="post">
        @csrf
        <x-validation-errors />
        <x-textinput formname="register" inputname="name" displayname="Nutzername" maxlength="85" :value="old('name')" :autofocus="true" :required="true" />
        <x-textinput formname="register" inputname="password" displayname="Passwort" type="password" autocomplete="new-password" :required="true" />
        <x-textinput formname="register" inputname="password_confirmation" displayname="Passwort wiederholen" type="password" autocomplete="new-password" :required="true" />
        <x-form.field id="terms" label="Nutzungsbedingungen">
            <x-slot:labelContent>Ich erkläre mich mit den <a href="{{ route('static.terms') }}">Nutzungsbedingungen</a> einverstanden.</x-slot:labelContent>
            <input {{ $component->controlAttributes() }} type="checkbox" name="terms" @checked(old('terms')) required>
        </x-form.field>
        <x-button type="submit" name="submit" value="Registrierung abschließen">Registrierung abschließen</x-button>
    </form>
</x-main-layout>
