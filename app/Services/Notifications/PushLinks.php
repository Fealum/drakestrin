<?php

namespace App\Services\Notifications;

use App\Support\PushKind;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use JsonException;

class PushLinks
{
    public const LOGIN_TOKEN = 'notification_login_token';

    public function url(PushKind $kind, int $contentId, int $recipientId): string
    {
        $ciphertext = Crypt::encryptString(json_encode([
            'kind' => $kind->value,
            'content' => $contentId,
            'recipient' => $recipientId,
            'expires' => now()->addDays(7)->timestamp,
        ], JSON_THROW_ON_ERROR));

        return route('notifications.open', rtrim(strtr($ciphertext, '+/', '-_'), '='), absolute: false);
    }

    /** @return array{kind: string, content: int, recipient: int, expires: int}|null */
    public function decode(string $token): ?array
    {
        try {
            $link = json_decode(Crypt::decryptString(strtr($token, '-_', '+/')), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            return null;
        }

        if (! is_string($link['kind'] ?? null) || ! is_int($link['content'] ?? null)
            || ! is_int($link['recipient'] ?? null) || ! is_int($link['expires'] ?? null)) {
            return null;
        }

        return $link;
    }
}
