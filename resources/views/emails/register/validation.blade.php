<p>Sali Vuz*,</p>
<p>wir freuen uns, dass Du Dich entschieden hast, Dich im <a href="{{ config('app.url') }}">{{ config('app.name') }}</a> zu registrieren!</p>
@php($confirmationUrl = route('register.registration', ['email' => $email, 'key' => $key]))
<p>Bestätige Deine E-Mail-Adresse, um Dein Konto einzurichten.</p>
<p><a href="{{ $confirmationUrl }}" style="display:inline-block;padding:10px 16px;background-color:#36731b;color:#fff;text-decoration:none;border-radius:4px;">E-Mail-Adresse bestätigen</a></p>
<p>Falls der Button bei Dir nicht funktioniert, kopiere diesen Link in Deinen Browser:</p>
<p style="overflow-wrap:anywhere;"><a href="{{ $confirmationUrl }}">{{ $confirmationUrl }}</a></p>
<p>Der Link ist {{ config('auth.valid_email_timeout') / 60 }} Stunden gültig. Aber keine Sorge: Sollte er verfallen, kannst Du jederzeit einen neuen beantragen.</p>
<p>Solltest Du diese Email nicht beantragt haben, bitten wir Dich, sie einfach zu ignorieren – es sei denn, Du hast nun Interesse bekommen, dann freuen wir uns auf Dich!</p>
<p>Mit besten Grüßen,</p> 
<p>die Administration</p>
<p>* Drakisch: Guten Tag.</p>
