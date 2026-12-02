<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

class RequestRegistrationEmail extends FormRequest
{
    public function rules(): array
    {
        return [
            'email' => 'bail|required|string|max:80|email:rfc,dns',
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => 'Bitte gib eine E-Mail-Adresse an.',
            'email.email' => 'Bitte prüfe die Schreibweise und gib eine E-Mail-Adresse an, die Nachrichten empfangen kann.',
            'email.max' => 'Die E-Mail-Adresse darf höchstens 80 Zeichen lang sein.',
        ];
    }

    protected function getRedirectUrl(): string
    {
        return route('register').'#registrierung';
    }
}
