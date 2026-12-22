<?php

declare(strict_types=1);

namespace App\Domains\Merchants\Data;

use App\Domains\Merchants\MerchantContract;

/** @phpstan-import-type Quote from MerchantContract */
final readonly class OfferTermsData
{
    /**
     * @param  Quote|null  $quote  Итоговые суммы по способам оплаты в копейках.
     */
    public function __construct(
        public ?int $priceKop,
        public ?array $quote,
        public bool $kycIncluded = false,
        public ?int $stock = null,
        public ?int $months = null,
        public ?int $days = null,
        public ?string $requirement = null,
        public ?string $source = null,
    ) {}
}
