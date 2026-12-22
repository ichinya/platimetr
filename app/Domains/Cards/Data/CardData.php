<?php

declare(strict_types=1);

namespace App\Domains\Cards\Data;

use App\Domains\Pricing\Currency;
use UnexpectedValueException;

final readonly class CardData
{
    public function __construct(
        public string $slug,
        public string $name,
        public string $currency = 'USD',
        public ?string $country = null,
        public ?string $network = null,
        public ?bool $walletSupport = null,
        public ?int $lifeMonths = null,
        public CardFeesData $fees = new CardFeesData,
        public CardFundingData $funding = new CardFundingData,
        public CardOptionsData $options = new CardOptionsData,
    ) {
        Currency::validate($currency);
        if ($lifeMonths !== null && $lifeMonths <= 0) {
            throw new UnexpectedValueException("Проверьте срок действия карты {$slug}.");
        }
    }
}
