<?php

namespace App\Services\Notifications;

use GuzzleHttp\Psr7\Uri;

final class WebPushConfiguration
{
    public static function enabled(): bool
    {
        return config('webpush.enabled')
            && filled(config('webpush.vapid.publicKey'))
            && filled(config('webpush.vapid.privateKey'));
    }

    public static function allowsEndpoint(string $endpoint): bool
    {
        if (! filter_var($endpoint, FILTER_VALIDATE_URL)) {
            return false;
        }

        $uri = new Uri($endpoint);
        $host = $uri->getHost();

        return $uri->getScheme() === 'https'
            && $uri->getPort() === null
            && $uri->getUserInfo() === ''
            && $uri->getFragment() === ''
            && strlen($uri->getPath()) > 1
            && (in_array($host, ['fcm.googleapis.com', 'updates.push.services.mozilla.com'], true)
                || str_ends_with($host, '.push.apple.com')
                || str_ends_with($host, '.notify.windows.com'));
    }

    public static function allowsUser(int $userId): bool
    {
        $pilot = config('webpush.pilot_user_ids');

        return $pilot === [] || in_array($userId, $pilot, true);
    }
}
