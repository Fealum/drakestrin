<?php

namespace App\Services\User;

use App\Data\User\CreateMessageData;
use App\Models\User;
use App\Models\User\Message;
use App\Repositories\User\ConversationRepository;
use App\Services\Notifications\QueueWebPush;
use Illuminate\Support\Facades\DB;

class MessageWriter
{
    public function __construct(
        private ConversationRepository $conversations,
        private QueueWebPush $push,
    ) {}

    public function create(User $sender, User $recipient, CreateMessageData $data): Message
    {
        return DB::transaction(function () use ($sender, $recipient, $data) {
            $message = $this->conversations->createMessage($sender, $recipient, $data);
            $this->push->privateMessage($message);

            return $message;
        });
    }
}
