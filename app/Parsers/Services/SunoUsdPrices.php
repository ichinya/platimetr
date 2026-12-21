<?php

declare(strict_types=1);

namespace App\Parsers\Services;

use UnexpectedValueException;

final class SunoUsdPrices
{
    /**
     * @param  array<array-key,mixed>  $plan
     * @param  array<string,int>  $usd
     * @return array<string,int>
     */
    public static function verify(array $plan, string $key, string $code, array $usd): array
    {
        $month = SunoAmount::cents($plan['monthly_price_usd'] ?? null);
        $year = SunoAmount::cents($plan['annual_price_usd'] ?? null);
        if ($key === 'free') {
            if ($month !== 0 || $year !== 0 || $plan['prices'] !== []) {
                throw new UnexpectedValueException('Изменились условия бесплатного тарифа Suno.');
            }

            return ['free' => 0];
        }
        if ($month === 0 || $year === 0 || ($usd['month'] ?? null) !== $month || ($usd['year'] ?? null) !== $year) {
            throw new UnexpectedValueException("Отсутствуют или расходятся цены USD для {$code}.");
        }

        return $usd;
    }
}
