<?php

namespace App\Http\Requests\Notifications;

use App\Data\Notifications\PushPreferences;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePushPreferencesRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'thread_replies' => ['sometimes', 'boolean'],
            'private_messages' => ['sometimes', 'boolean'],
        ];
    }

    public function toData(): PushPreferences
    {
        return new PushPreferences($this->boolean('thread_replies'), $this->boolean('private_messages'));
    }
}
