<?php

declare(strict_types=1);

namespace App\Parsers\Support;

final class StructuredOffers
{
    /** @return iterable<array<array-key,mixed>> */
    public static function fromScript(string $script): iterable
    {
        $data = json_decode($script, true, flags: JSON_THROW_ON_ERROR);
        $products = self::entries($data['@graph'] ?? $data);
        foreach ($products as $product) {
            if (($product['@type'] ?? null) !== 'Product' || ! is_array($product['offers'] ?? null)) {
                continue;
            }
            yield from self::entries($product['offers']);
        }
    }

    /** @return list<array<array-key,mixed>> */
    public static function entries(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_is_list($value) ? array_values(array_filter($value, is_array(...))) : [$value];
    }
}
