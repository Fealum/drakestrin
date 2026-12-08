<?php

namespace App\Data\Library;

final readonly class PageData
{
    public function __construct(
        public string $name,
        public string $title,
        public string $text,
        public ?int $sort,
        public int $parentId,
        public ?string $slug = null,
        public bool $keepRedirect = true,
    ) {}

    public function attributes(): array
    {
        return [
            'name' => $this->name,
            'title' => $this->title,
            'text' => $this->text,
            'page_id' => $this->parentId,
        ];
    }
}
