<?php

declare(strict_types=1);

namespace App\Domains\Cards\Data;

final readonly class CardFeeData
{
    public function __construct(
        public string $currency,
        public int $fixedMinor,
        public int $feeBps,
        public ?int $minimumFeeMinor = null,
    ) {}

    public function fixedAmount(): float
    {
        return $this->fixedMinor / 100;
    }

    public function percent(): float
    {
        return $this->feeBps / 100;
    }

    public function minimumAmount(): ?float
    {
        return $this->minimumFeeMinor === null ? null : $this->minimumFeeMinor / 100;
    }
}
