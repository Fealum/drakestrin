<?php

namespace App\Support;

enum PushKind: string
{
    case ThreadReply = 'thread_reply';
    case PrivateMessage = 'private_message';

    public function body(): string
    {
        return match ($this) {
            self::ThreadReply => 'Neuer Beitrag in einem abonnierten Thema',
            self::PrivateMessage => 'Neue private Nachricht',
        };
    }

    public function fallbackRoute(): string
    {
        return match ($this) {
            self::ThreadReply => 'subscriptions.index',
            self::PrivateMessage => 'conversation',
        };
    }
}
