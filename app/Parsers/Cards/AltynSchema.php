<?php

declare(strict_types=1);

namespace App\Parsers\Cards;

use Dom\HTMLDocument;
use UnexpectedValueException;

final class AltynSchema
{
    /** @return array{string,array<string,string>} */
    public static function read(string $snapshot): array
    {
        $document = HTMLDocument::createFromString($snapshot, LIBXML_NOERROR, 'UTF-8');
        $offer = null;
        $answers = [];
        foreach ($document->querySelectorAll('script[type="application/ld+json"]') as $script) {
            $data = json_decode((string) $script->textContent, true, flags: JSON_THROW_ON_ERROR);
            if (($data['@type'] ?? null) === 'Product' && in_array($data['url'] ?? null, [AltynCardTerms::SOURCE, AltynCardTerms::SECONDARY_SOURCE], true)) {
                if ($offer !== null || ($data['offers']['priceCurrency'] ?? null) !== 'RUB') {
                    throw new UnexpectedValueException('У Алтына нет однозначной цены выпуска в рублях.');
                }
                $offer = $data['offers'];
            }
            if (($data['@type'] ?? null) === 'FAQPage' && is_array($data['mainEntity'] ?? null)) {
                $answers = AltynFaq::answers($data['mainEntity'], $answers);
            }
        }
        $price = $offer['price'] ?? null;
        if (! is_string($price) && ! is_int($price)) {
            throw new UnexpectedValueException('Не найдена цена выпуска карты Алтын в данных Product.');
        }

        return [(string) $price, $answers];
    }
}
