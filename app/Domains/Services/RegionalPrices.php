<?php

declare(strict_types=1);

namespace App\Domains\Services;

use App\Parsers\Rates\CbrUsdRate;
use UnexpectedValueException;

final class RegionalPrices
{
    /** @return array<string,int>|null */
    public static function validated(mixed $regionalPrices, int $cents, string $name): ?array
    {
        if ($regionalPrices !== null) {
            if (! is_array($regionalPrices) || $cents === 0) {
                throw new UnexpectedValueException("Проверьте местные цены тарифа {$name}.");
            }
            foreach ($regionalPrices as $code => $amount) {
                if (! is_string($code) || $code === 'USD' || ! isset(CbrUsdRate::CURRENCIES[$code]) || ! is_int($amount) || $amount <= 0 || $amount > 9_999_999_999) {
                    throw new UnexpectedValueException("Проверьте местную цену тарифа {$name}.");
                }
            }
        }

        /** @var array<string,int>|null */
        return $regionalPrices;
    }
}
