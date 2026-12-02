<x-main-layout title="E-Mail-Adresse bestätigen" :no-breadcrumbs="true">
    <p>Schau im Postfach für <strong>{{ $email }}</strong> nach dem Bestätigungslink. Damit kannst Du Dein Konto einrichten. Der Link ist {{ config('auth.valid_email_timeout') / 60 }} Stunden gültig.</p>
    <p>Falls keine E-Mail ankommt, prüfe auch den Spamordner.</p>
    @error('email') <p class="notice notice_error">{{ $message }}</p> @enderror
    <form class="entry-actions" action="{{ route('register.resend') }}" method="post">
        @csrf
        <x-button type="submit">Link erneut senden</x-button>
        <a href="{{ route('register') }}#registrierung">Adresse ändern</a>
    </form>
</x-main-layout>
