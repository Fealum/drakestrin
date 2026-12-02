<?php

namespace App\Data\User;

use App\Models\User\Character;

class CharacterDetails
{
    public function __construct(
        public readonly ?string $peopleKey,
        public readonly ?int $provinceId,
        public readonly bool $outsideRealm,
        public readonly string $location,
        public readonly string $work,
    ) {}

    public static function fromArray(array $data): self
    {
        $origin = $data['origin_territory_id'] ?? null;
        $outsideRealm = $origin === Character::ORIGIN_OUTSIDE_REALM;

        return new self(
            peopleKey: $data['people_key'] ?? null,
            provinceId: $origin !== null && ! $outsideRealm ? (int) $origin : null,
            outsideRealm: $outsideRealm,
            location: $data['location'] ?? '',
            work: $data['work'] ?? '',
        );
    }

    public function attributes(): array
    {
        return [
            'people_key' => $this->peopleKey,
            'origin_territory_id' => $this->provinceId,
            'location' => $this->location,
            'work' => $this->work,
        ];
    }
}
