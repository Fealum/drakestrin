<?php

namespace App\Http\Requests\User;

use App\Data\User\CreateMessageData;
use Illuminate\Foundation\Http\FormRequest;

class StoreMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ! $this->user()->is($this->route('user'));
    }

    public function rules(): array
    {
        return ['message' => ['required', 'string']];
    }

    public function toData(): CreateMessageData
    {
        return new CreateMessageData($this->validated('message'));
    }
}
