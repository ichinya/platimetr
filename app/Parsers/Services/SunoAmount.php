<?php

declare(strict_types=1);

namespace App\Parsers\Services;

use App\Domains\Pricing\PriceValues;
use UnexpectedValueException;

final class SunoAmount
{
    public static function cents(mixed $value): int
    {
        if ((! is_int($value) && ! is_float($value)) || ! is_finite($value)
            || ! preg_match('/^(\d{1,8})(?:\.(\d{1,2}))?$/D', json_encode($value, JSON_THROW_ON_ERROR), $parts)) {
            throw new UnexpectedValueException('Некорректная цена Suno.');
        }

        return PriceValues::hundredths($parts[1], $parts[2] ?? '');
    }
}
