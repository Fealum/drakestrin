<?php

namespace App\Http\Requests\Library;

use Illuminate\Foundation\Http\FormRequest;

class MovePageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('page')) ?? false;
    }

    public function rules(): array
    {
        return [
            'before' => ['nullable', 'required_without:after', 'prohibits:after', 'integer', 'min:1'],
            'after' => ['nullable', 'required_without:before', 'prohibits:before', 'integer', 'min:1'],
        ];
    }
}
