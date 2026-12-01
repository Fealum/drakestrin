<?php

namespace App\Data\Economy;

final readonly class SiteHistoryEntry
{
    public function __construct(
        public string $type,
        public int $id,
        public string $label,
        public int $effectiveAt,
        public ?int $recordedAt,
        public array $details,
        public ?int $postId = null,
        public ?int $threadId = null,
        public ?string $groupKey = null,
    ) {}
}
