<?php

namespace App\Http\Requests\Notifications;

use App\Data\Notifications\PushSubscriptionData;
use App\Services\Notifications\WebPushConfiguration;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class RegisterPushSubscriptionRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'endpoint' => ['bail', 'required', 'string', 'max:2048', 'url:https', function (string $attribute, string $value, Closure $fail) {
                if (! WebPushConfiguration::allowsEndpoint($value)) {
                    $fail('Dieser Browser-Pushdienst wird nicht unterstützt.');
                }
            }],
            'keys' => ['required', 'array:p256dh,auth'],
            'keys.p256dh' => ['bail', 'required', 'string', 'regex:/^B[A-Za-z0-9_-]{86}$/D', function (string $attribute, string $value, Closure $fail) {
                $point = base64_decode(strtr($value, '-_', '+/'), true);
                // PEM-encoded SubjectPublicKeyInfo header for an uncompressed P-256 point.
                $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').$point;
                $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";

                if (openssl_pkey_get_public($pem) === false) {
                    $fail('Der Browser hat einen ungültigen Schlüssel übermittelt.');
                }
            }],
            'keys.auth' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{22}$/D'],
        ];
    }

    public function toData(): PushSubscriptionData
    {
        return new PushSubscriptionData(
            $this->validated('endpoint'),
            $this->validated('keys.p256dh'),
            $this->validated('keys.auth'),
        );
    }
}
