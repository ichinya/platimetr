<?php

declare(strict_types=1);

namespace App\Domains\Cards\Data;

use UnexpectedValueException;

final readonly class CardFeesData
{
    public function __construct(
        public ?float $issueRub = null,
        public ?float $issueUsd = null,
        public ?float $purchaseFeeUsd = null,
        public ?float $purchasePercent = null,
        public ?float $monthlyUsd = null,
        public ?float $inactiveMonthlyUsd = null,
        public ?float $afterFirstYearMonthlyUsd = null,
        public ?int $conversionBps = null,
        public ?float $conversionFeeUsd = null,
        public ?float $monthlyLimitUsd = null,
    ) {
        if (($conversionBps === null) !== ($conversionFeeUsd === null)) {
            throw new UnexpectedValueException('Укажите процент и фиксированную часть комиссии за конвертацию.');
        }
    }
}
