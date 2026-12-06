<?php

namespace App\Data\Notifications;

final readonly class PushPreferences
{
    public function __construct(
        public bool $threadReplies,
        public bool $privateMessages,
    ) {}

    public function attributes(): array
    {
        return [
            'thread_replies' => $this->threadReplies,
            'private_messages' => $this->privateMessages,
        ];
    }
}
