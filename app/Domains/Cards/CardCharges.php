<?php

declare(strict_types=1);

namespace App\Domains\Cards;

/** @phpstan-import-type CardFee from CardContract */
final class CardCharges
{
    public static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, ',', ' '), '0'), ',');
    }

    /** @param CardFee|null $fee */
    public static function charge(?object $fee, bool $freeLabel = false): string
    {
        if (! $fee) {
            return 'Нет данных';
        }
        if ($fee->fixed_minor === 0 && $fee->fee_bps === 0 && $freeLabel) {
            return 'Бесплатно';
        }
        $parts = [];
        if ($fee->fixed_minor || ! $fee->fee_bps) {
            $parts[] = number_format($fee->fixed_minor / 100, $fee->fixed_minor % 100 ? 2 : 0, ',', ' ').($fee->currency === 'RUB' ? ' ₽' : ' $');
        }
        if ($fee->fee_bps) {
            $parts[] = self::number($fee->fee_bps / 100).'%';
        }

        return implode(' + ', $parts);
    }

    /** @param CardFee|null $fee */
    public static function issueFee(?object $fee, string $currency): ?float
    {
        if ($fee === null) {
            return null;
        }

        return $fee->currency === $currency ? $fee->fixed_minor / 100 : 0;
    }
}
