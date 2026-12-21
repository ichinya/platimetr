<?php

declare(strict_types=1);

namespace App\Parsers\Cards;

use UnexpectedValueException;

final class AltynLimits
{
    /** @return array{per_payment_usd: int, per_day_usd: ?int, per_month_usd?: null} */
    public static function parse(string $text): array
    {
        if (preg_match('/^До ([\d ]+) \$ на одну операцию и до ([\d ]+) \$ в сутки\.?$/uD', $text, $values)) {
            $single = AltynAmounts::wholeUsd($values[1]);
            $daily = AltynAmounts::wholeUsd($values[2]);
            if ($single === 0 || $daily < $single) {
                throw new UnexpectedValueException('Проверьте соотношение лимитов Алтына.');
            }

            return ['per_payment_usd' => $single, 'per_day_usd' => $daily];
        }
        if (preg_match('/^(?:До )?([\d ]+) \$ на одну операцию, дневного и месячного лимита нет\.(?: Если .*)?$/uD', $text, $values)
            && ($single = AltynAmounts::wholeUsd($values[1])) > 0) {
            return ['per_payment_usd' => $single, 'per_day_usd' => null, 'per_month_usd' => null];
        }

        throw new UnexpectedValueException('Не удалось определить лимиты Алтына на операцию и на сутки.');
    }
}
