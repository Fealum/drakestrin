<?php

namespace App\Data\Notifications;

final readonly class PushTarget
{
    public function __construct(
        public string $route,
        public int $routeId,
        public int $groupId,
        public bool $unread,
    ) {}
}
