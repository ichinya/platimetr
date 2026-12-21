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
            $data = json_decode($script->textContent, true, flags: JSON_THROW_ON_ERROR);
            $products = $data['@graph'] ?? (array_is_list($data) ? $data : [$data]);
            foreach ($products as $product) {
                if (($product['@type'] ?? null) !== 'Product' || ! is_array($product['offers'] ?? null)) {
                    continue;
                }
                $offers = $product['offers'];
                foreach (array_is_list($offers) ? $offers : [$offers] as $offer) {
                    $plan = $this->identify($offer['name'] ?? '');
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
                        $unit = $period === 'year' ? 'ANN' : 'MON';
                        $specs = $offer['priceSpecification'] ?? [];
                        $matches = 0;
                        foreach (array_is_list($specs) ? $specs : [$specs] as $spec) {
                            if (($spec['referenceQuantity']['unitCode'] ?? null) === $unit
                                && ($spec['referenceQuantity']['value'] ?? null) === 1
                                && ($spec['priceCurrency'] ?? null) === 'USD'
                                && $this->cents((string) ($spec['price'] ?? '')) === $cents) {
                                $matches++;
                            }
                        }
                        if ($matches !== 1) {
                            throw new UnexpectedValueException('Не подтверждена сумма за весь период '.static::SERVICE.' '.$name.'.');
                        }
                    }
                    yield [$name, $period, $cents];
                }
            }
        }
    }
}
