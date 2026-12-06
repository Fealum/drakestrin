<?php

namespace App\Services\Notifications;

use App\Models\User\WebPushSubscription;
use GuzzleHttp\Exception\TransferException;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Throwable;

class WebPushTransport
{
    public function send(WebPushSubscription $device, array $payload, string $topic, int $ttl): ?ResponseInterface
    {
        try {
            if (! WebPushConfiguration::allowsEndpoint($device->endpoint)) {
                throw new RuntimeException;
            }

            $sender = new WebPush(
                ['VAPID' => config('webpush.vapid')],
                ['contentType' => 'application/json'],
                timeout: 10,
                clientOptions: ['allow_redirects' => false, 'connect_timeout' => 5],
            );

            $report = $sender->sendOneNotification(Subscription::create([
                'endpoint' => $device->endpoint,
                'publicKey' => $device->public_key,
                'authToken' => $device->auth_token,
                'contentEncoding' => 'aes128gcm',
            ]), json_encode($payload, JSON_THROW_ON_ERROR), [
                'TTL' => $ttl,
                'urgency' => 'normal',
                'topic' => $topic,
            ]);

            return $report->getResponse();
        } catch (TransferException) {
            return null;
        } catch (Throwable) {
            // Library exceptions may include the endpoint, request or credentials.
            throw new RuntimeException('Web Push configuration or subscription could not be used.');
        }
    }
}
