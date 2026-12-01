<?php

namespace App\Http\Requests\Economy;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSiteScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('site')) ?? false;
    }

    public function rules(): array
    {
        return ['start_hour' => ['required', 'integer', 'between:0,23']];
    }

    protected function getRedirectUrl(): string
    {
        return route('company.view', $this->route('company')).'#site-'.$this->route('site')->id;
    }
}
