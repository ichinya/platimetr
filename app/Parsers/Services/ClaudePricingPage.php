<?php

declare(strict_types=1);

namespace App\Parsers\Services;

use App\Domains\Pricing\PriceValues;
use Dom\Element;
use Dom\HTMLDocument;
use UnexpectedValueException;

final class ClaudePricingPage
{
    /**
     * @param  array<string,mixed>  $plans
     * @return array<string,int>
     */
    public static function amounts(string $html, array $plans): array
    {
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
        $amounts = [];
        /** @var Element $element */
        foreach ($document->querySelectorAll('[data-plan]') as $element) {
            $key = $element->getAttribute('data-plan') ?? '';
            $field = $element->getAttribute('data-plan-field') ?? 'amount';
            if (! isset($plans[$key]) || $field === 'amount_per_month') {
                continue;
            }

            if (isset($amounts[$key]) || ! in_array($field, ['amount', 'amount_total'], true)
                || ! preg_match('/^\$(\d{1,8})(?:\.(\d{1,2}))?$/D', trim($element->textContent ?? ''), $parts)) {
                throw new UnexpectedValueException("Неоднозначная цена на странице Claude для {$key}.");
            }

            $amounts[$key] = PriceValues::hundredths($parts[1], $parts[2] ?? '');
        }

        return $amounts;
    }
}
