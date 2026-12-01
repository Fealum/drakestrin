<?php

namespace App\Http\Requests\Economy;

use App\Models\Economy\CompanyOwner;
use Illuminate\Foundation\Http\FormRequest;

class LeaveCompanyOwnershipRequest extends FormRequest
{
    public function authorize(): bool
    {
        $owner = $this->route('owner');

        return $this->user() && $owner instanceof CompanyOwner
            && (int) $owner->character?->user_id === (int) $this->user()->id;
    }

    public function rules(): array
    {
        return ['confirmed' => ['required', 'accepted']];
    }

    public function messages(): array
    {
        return ['confirmed.required' => 'Bitte bestätige das Ausscheiden als Eigentümer.',
            'confirmed.accepted' => 'Bitte bestätige das Ausscheiden als Eigentümer.'];
    }
}
