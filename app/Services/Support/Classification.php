<?php

namespace App\Services\Support;

use App\Enums\TicketCategory;

final readonly class Classification
{
    public function __construct(
        public TicketCategory $category,
        public string $source,   // rules | ai
    ) {}
}
