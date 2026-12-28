<?php

declare(strict_types=1);

namespace App\Domains\Pricing;

use UnexpectedValueException;

final class PriceValues
{
    /**
     * @param  array<string,int|string>  $key
     * @param  array<string,int|float|string|null>  $values
     */
    public static function validate(string $table, array $key, array $values): void
    {
        Currency::validate((string) $key['currency']);
        if ($table === 'plan_prices' && trim((string) $key['market']) === '') {
            throw new UnexpectedValueException('Укажите регион цены тарифа.');
        }
        if (isset($values['fixed_minor']) && (! is_int($values['fixed_minor']) || $values['fixed_minor'] < 0)) {
            throw new UnexpectedValueException('Фиксированная комиссия должна быть целым неотрицательным числом в минимальных единицах валюты.');
        }
        if ($table === 'merchant_offer_prices' && (! is_int($values['amount_minor']) || $values['amount_minor'] <= 0)) {
            throw new UnexpectedValueException('Цена предложения должна быть положительным целым числом копеек.');
        }
        if ($table === 'merchant_payment_methods' && ($key['method'] === 'base' || ! is_int($values['fee_bps']) || $values['fee_bps'] <= -10_000)) {
            throw new UnexpectedValueException('Проверьте способ оплаты и размер скидки посредника.');
        }
    }

    public static function usdCents(?string $value): ?int
    {
        if (in_array($value, [null, ''], true)) {
            return null;
        }

        if (! preg_match('/^(\d+)(?:[.,](\d{1,2}))?$/D', $value, $parts)) {
            throw new \InvalidArgumentException('Укажите цену в долларах с точностью до цента.');
        }

        return self::hundredths($parts[1], $parts[2] ?? '');
    }

    public static function hundredths(string $whole, string $fraction = ''): int
    {
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }
}
