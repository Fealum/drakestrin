<x-main-layout title="Neues Passwort setzen" :no-breadcrumbs="true">
	<p>Bitte trage nun Dein neues Passwort ein.</p>
    <form class="form-fields" name="new_password" action="{{ route('log.new_password', ['email' => $email, 'key' => $key]) }}" method="post">
        @csrf
        <x-validation-errors />
        <x-textinput formname="new_password" inputname="password" displayname="Passwort" type="password" autocomplete="new-password" :autofocus="true" :required="true" />
        <x-textinput formname="new_password" inputname="password_confirmation" displayname="Passwort wiederholen" type="password" autocomplete="new-password" :required="true" />
        <x-button type="submit" name="submit" value="Passwort ändern">Passwort ändern</x-button>
    </form>
</x-main-layout>
