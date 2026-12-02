<?php

namespace App\Http\Requests\User;

use App\Data\User\CharacterDetails;
use App\Models\Territory\Territory;
use App\Models\User\Character;
use App\Repositories\User\CharacterBackgroundRepository;
use App\Services\PermissionService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CharacterRequest extends FormRequest
{
    public function authorize(PermissionService $permissions): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        $character = $this->route('character');
        if ($character instanceof Character) {
            return $user->id === $character->user_id || $permissions->allows('editcharacter', $character, $user);
        }

        $owner = $this->route('user');

        return $permissions->allowsOwn('createcharacter', $owner, $owner->id, $user);
    }

    public function rules(CharacterBackgroundRepository $backgrounds): array
    {
        if (! $this->isMethod('post')) {
            return [];
        }

        $forCreation = $this->routeIs('user.create_character');
        $details = [
            'people_key' => ['nullable', 'string', Rule::in(array_keys($backgrounds->people($forCreation)))],
            'origin_territory_id' => $this->input('origin_territory_id') === Character::ORIGIN_OUTSIDE_REALM
                ? [Rule::in([Character::ORIGIN_OUTSIDE_REALM])]
                : ['nullable', 'integer', Rule::exists('territories', 'id')
                    ->where('parent_id', Territory::EMPIRE_ID)->where('type', Territory::PROVINCE_TYPE)],
            'location' => ['nullable', 'string', 'max:250'],
            'work' => ['nullable', 'string', 'max:250'],
        ];

        if ($forCreation) {
            return ['name' => ['required', 'string', 'max:85']] + $details;
        }

        return $details + [
            'usertext' => ['nullable', 'string'],
            'gender' => ['nullable', 'integer', 'in:0,1,2'],
            'birthday' => ['nullable', 'integer', 'min:0'],
            'interests' => ['nullable', 'string', 'max:255'],
            'changeavatar' => ['nullable', 'boolean'],
            'avatar' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:500'],
        ];
    }

    public function details(): array
    {
        $data = $this->validated();
        $details = CharacterDetails::fromArray($data);
        $attributes = array_intersect_key($details->attributes(), $data);

        if (array_key_exists('origin_territory_id', $data)) {
            $attributes['origin_outside_realm'] = $details->outsideRealm;
        }

        return $attributes;
    }
}
