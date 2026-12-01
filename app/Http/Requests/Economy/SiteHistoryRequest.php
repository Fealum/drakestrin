<?php

namespace App\Http\Requests\Economy;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SiteHistoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewHistory', $this->route('site')) ?? false;
    }

    public function rules(): array
    {
        return ['filter' => ['sometimes', Rule::in(['all', 'transfers', 'production', 'personnel'])], 'worker' => ['nullable', 'integer', 'min:1']];
    }
}
