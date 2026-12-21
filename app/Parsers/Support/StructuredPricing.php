<?php

declare(strict_types=1);

namespace App\Parsers\Support;

use UnexpectedValueException;

abstract class StructuredPricing extends ServicePricing
{
    /** @return array{string, 'free'|'month'|'year'}|null */
    abstract protected function identify(string $name): ?array;

    protected function prices(string $snapshot): iterable
    {
        foreach ($this->document($snapshot)->querySelectorAll('script[type="application/ld+json"]') as $script) {
            foreach (StructuredOffers::fromScript((string) $script->textContent) as $offer) {
                $plan = $this->identify((string) ($offer['name'] ?? ''));
                if ($plan === null || ($offer['@type'] ?? null) !== 'Offer') {
                    continue;
                }
                [$name, $period] = $plan;
                $price = $offer['price'] ?? null;
                if (($offer['priceCurrency'] ?? null) !== 'USD' || (! is_string($price) && ! is_int($price))) {
                    throw new UnexpectedValueException('Проверьте валюту и цену '.static::SERVICE.'.');
                }
                $cents = $this->cents((string) $price);
                if ($period !== 'free') {
                    PriceSpecification::verify(StructuredOffers::entries($offer['priceSpecification'] ?? []), $period, $cents, $this->cents(...), static::SERVICE.' '.$name);
                }
                yield [$name, $period, $cents];
            }
        }
    }
}
