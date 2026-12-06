<?php

namespace App\Services\Notifications;

use App\Models\User;
use App\Repositories\Notifications\UnreadThreadRepository;
use App\Repositories\User\ConversationRepository;

class UnreadStatus
{
    public function __construct(
        private ConversationRepository $conversations,
        private UnreadThreadRepository $threads,
    ) {}

    /** @return array{private_messages: bool, subscribed_threads: bool} */
    public function forUser(User $user): array
    {
        return [
            'private_messages' => $this->conversations->hasUnread($user),
            'subscribed_threads' => $this->threads->hasUnreadSubscription($user),
        ];
    }
}
