<?php

namespace App\Data\User;

use App\Models\User;
use App\Models\User\Message;

final readonly class ConversationSummary
{
    public function __construct(
        public Message $latestMessage,
        public User $otherUser,
        public int $messageCount,
    ) {}
}
