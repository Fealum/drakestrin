<?php

namespace App\Data\Encyclopedia;

use App\Models\Encyclopedia\Page;

class ArticleTeaser
{
    public function __construct(
        public readonly Page $page,
        public readonly string $text,
    ) {}
}
