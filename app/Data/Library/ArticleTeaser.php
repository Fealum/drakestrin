<?php

namespace App\Data\Library;

use App\Models\Library\Page;

class ArticleTeaser
{
    public function __construct(
        public readonly Page $page,
        public readonly string $text,
    ) {}
}
