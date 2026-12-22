<?php

declare(strict_types=1);

namespace App\Domains\Cards\Data;

final readonly class CardSourceData
{
    public function __construct(
        public ?string $sourceUrl = null,
        public ?string $referenceUrl = null,
        public ?string $sourceDate = null,
        public ?string $termsCheckedOn = null,
        public ?string $sourceLabel = null,
        public ?string $dateLabel = null,
        public ?string $rateLabel = null,
        public bool $rateIsEstimated = false,
    ) {}
}
