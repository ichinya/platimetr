<?php

declare(strict_types=1);

namespace App\Domains\Cards\Data;

final readonly class CardFundingData
{
    public function __construct(
        public ?float $topupPercent = null,
        public ?float $minBankFeeRub = null,
        public ?float $transferPercent = null,
        public ?float $minFundingRub = null,
        public ?float $minTransferUsd = null,
        public ?float $rate = null,
        public ?string $rateDate = null,
    ) {}
}
