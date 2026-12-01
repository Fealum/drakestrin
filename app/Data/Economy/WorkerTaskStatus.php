<?php

namespace App\Data\Economy;

final readonly class WorkerTaskStatus
{
    public function __construct(
        public string $label,
        public ?int $completesAt,
        public bool $stopping,
        public array $shortages = [],
        public ?int $nextStartAt = null,
    ) {}
}
