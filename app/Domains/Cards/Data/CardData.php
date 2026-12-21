<?php

declare(strict_types=1);

namespace App\Domains\Cards\Data;

use App\Domains\Pricing\Currency;
use UnexpectedValueException;

final readonly class CardData
{
    public ?string $sourceUrl;

    public ?string $sourceDate;

    /** @param array{sourceUrl?:string,sourceDate?:string,...<string,mixed>} $options */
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
        public array $options = [],
    ) {
        Currency::validate($currency);
        if ($lifeMonths !== null && $lifeMonths <= 0) {
            throw new UnexpectedValueException("Проверьте срок действия карты {$slug}.");
        }
        $this->sourceUrl = $options['sourceUrl'] ?? null;
        $this->sourceDate = $options['sourceDate'] ?? null;
    }

    /** @return array<string,mixed> */
    public function calculatorOptions(string $serviceName): array
    {
        $options = $this->options;
        unset($options['sourceUrl']);

        return $options + [
            'sourceDate' => null,
            'fundingMethods' => ['sbp'], 'fieldStepKop' => 1, 'bankFeeStepKop' => 1, 'minTransferBasis' => null,
            'renewalRub' => null, 'renewalUsd' => null, 'affiliateUrl' => null, 'status' => 'estimate',
            'dateLabel' => $this->sourceDate ?? 'Дата не указана', 'sourceLabel' => $serviceName,
        ];
    }
}
