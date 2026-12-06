<?php

namespace App\Data\Notifications;

final readonly class PushSubscriptionData
{
    public function __construct(
        public string $endpoint,
        public string $publicKey,
        public string $authToken,
    ) {}
}
