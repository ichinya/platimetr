<?php

declare(strict_types=1);

namespace App\Parsers\Services;

use UnexpectedValueException;

final class CodexReference
{
    public static function attribute(string $attributes, string $key): ?string
    {
        if (preg_match_all('/\s'.preg_quote($key, '/').'="([^"]*)"/', $attributes, $matches) !== 1) {
            return null;
        }

        return $matches[1][0];
    }

    /** @return list<int> */
    public static function proAmounts(string $details, int $minimum): array
    {
        $details = preg_replace('/\s+/', ' ', $details);
        if (preg_match_all('/Plans at \$(\d{1,8}), \$(\d{1,8}), or \$(\d{1,8}) USD per month/', $details, $matches, PREG_SET_ORDER) !== 1) {
            throw new UnexpectedValueException('Не удалось определить три уровня Pro в таблице USD.');
        }

        $amounts = array_map(static fn (string $dollars): int => (int) $dollars * 100, array_slice($matches[0], 1));
        sort($amounts);
        if ($amounts[0] !== $minimum || count(array_unique($amounts)) !== 3) {
            throw new UnexpectedValueException('Уровни Pro не согласуются с минимальной ценой.');
        }

        return $amounts;
    }
}
