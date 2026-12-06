<?php

namespace App\Data\User;

final readonly class CreateMessageData
{
    public function __construct(public string $message) {}
}
