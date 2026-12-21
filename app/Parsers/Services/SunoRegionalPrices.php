<?php

declare(strict_types=1);

namespace App\Parsers\Services;

use App\Parsers\Rates\CbrUsdRate;
use UnexpectedValueException;

final class SunoRegionalPrices
{
    /**
     * @return array<string,array<string,int>>
     */
    public static function byCurrency(mixed $prices, string $code): array
    {
        if (! is_array($prices) || ! array_is_list($prices)) {
            throw new UnexpectedValueException("Нет списка цен для {$code}.");
        }
        $byCurrency = [];
        foreach ($prices as $price) {
            $currency = $price['currency'] ?? null;
            if (! is_string($currency) || ! isset(CbrUsdRate::CURRENCIES[$currency])) {
                continue;
            }

            $period = $price['period_type'] ?? null;
            if (! in_array($period, ['month', 'year'], true) || isset($byCurrency[$currency][$period])) {
                throw new UnexpectedValueException("Неоднозначный период оплаты для {$code} в {$currency}.");
            }
            $amount = SunoAmount::cents($price['price'] ?? null);
            if ($amount === 0) {
                throw new UnexpectedValueException("Нулевая цена для {$code} в {$currency}.");
            }
            $byCurrency[$currency][$period] = $amount;
        }

        return $byCurrency;
    }

    /**
     * @param  array<string,array<string,int>>  $byCurrency
     * @return array<string,int>
     */
    public static function forPeriod(array $byCurrency, string $period): array
    {
        $regional = [];
        foreach ($byCurrency as $currency => $amounts) {
            if (! isset($amounts[$period])) {
                continue;
            }

            $regional[$currency] = $amounts[$period];
        }

        return $regional;
    }
}
