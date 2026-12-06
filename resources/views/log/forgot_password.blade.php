<x-main-layout title="Passwort vergessen" :no-breadcrumbs="true">
	<p>Um ein neues Passwort zu erhalten, gib unten die Email-Adresse ein, auf welche Dein Account registriert wurde. An diese wird sodann ein Link geschickt, mit dem Du ein neues Passwort beantragen kannst.</p>
    <form class="form-fields" name="forgot_password" action="{{ route('log.forgot_password') }}" method="post">
        @csrf
        <x-validation-errors />
        <x-textinput formname="forgot_password" inputname="email" displayname="E-Mail-Adresse" maxlength="85" type="email" placeholder="email@domain.de" autocomplete="email" :value="old('email')" :autofocus="true" :required="true" />
        <x-button type="submit" name="submit" value="Link anfordern">Link anfordern</x-button>
    </form>
</x-main-layout>
