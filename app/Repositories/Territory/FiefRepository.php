<?php

namespace App\Repositories\Territory;

use App\Models\Territory\Territory;

class FiefRepository
{
    public function random(): ?Territory
    {
        return Territory::query()->fiefs()
            ->whereHas('capital')
            ->with(['capital:id,name', 'ruler:id,name,gender'])
            ->inRandomOrder()
            ->get(['id', 'name', 'type', 'capital_id', 'character_id', 'area', 'population'])
            ->first(fn (Territory $fief) => is_file(public_path($fief->coatOfArmsPath())));
    }
}
