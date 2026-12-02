<?php

namespace App\Data\Board;

use App\Models\Board\Board;

class OnboardingBoardSuggestion
{
    public function __construct(
        public readonly Board $board,
        public readonly string $description,
    ) {}
}
