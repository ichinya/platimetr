<?php

declare(strict_types=1);

namespace App\Domains\Cards\Data;

final readonly class CardTopUpData
{
    /** @param list<string> $fundingMethods */
    public function __construct(
        public array $fundingMethods = ['sbp'],
        public bool $directToCard = false,
        public int $fieldStepKop = 1,
        public int $bankFeeStepKop = 1,
        public ?string $minTransferBasis = null,
    ) {}
}
