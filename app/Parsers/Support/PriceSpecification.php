<?php

declare(strict_types=1);

namespace App\Parsers\Support;

use UnexpectedValueException;

final class PriceSpecification
{
    /**
     * @param  list<array<array-key,mixed>>  $specs
     * @param  callable(string):int  $toCents
     */
    public static function verify(array $specs, string $period, int $cents, callable $toCents, string $name): void
    {
        $unit = $period === 'year' ? 'ANN' : 'MON';
        $matches = 0;
        foreach ($specs as $spec) {
            if (($spec['referenceQuantity']['unitCode'] ?? null) !== $unit
                || ($spec['referenceQuantity']['value'] ?? null) !== 1
                || ($spec['priceCurrency'] ?? null) !== 'USD'
                || $toCents((string) ($spec['price'] ?? '')) !== $cents) {
                continue;
            }

            $matches++;
        }
        if ($matches !== 1) {
            throw new UnexpectedValueException('Не подтверждена сумма за весь период '.$name.'.');
        }
    }
}
