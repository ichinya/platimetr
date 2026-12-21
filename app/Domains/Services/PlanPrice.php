<?php

declare(strict_types=1);

namespace App\Domains\Services;

use UnexpectedValueException;

final class PlanPrice
{
    /** @param array<string,int>|null $regionalPrices */
    private function __construct(public readonly int $cents, public readonly string $period, public readonly ?array $regionalPrices) {}

    /** @param array<string,mixed> $record */
    public static function fromRecord(array $record, string $name): self
    {
        $cents = $record['amount_minor'] ?? null;
        $regionalPrices = $record['regional_prices'] ?? null;
        if (($record['currency'] ?? null) !== 'USD' || ! is_int($cents) || $cents < 0 || $cents > 99_999_999) {
            throw new UnexpectedValueException("Проверьте сумму в USD для тарифа {$name}.");
        }
        $period = match ($record['period'] ?? null) {
            'P1M' => 'месяц',
            'P1Y' => 'год',
            null => 'бессрочно',
            default => throw new UnexpectedValueException("Неизвестный период тарифа {$name}."),
        };
        if (($cents === 0) !== ($period === 'бессрочно')) {
            throw new UnexpectedValueException("Цена и период тарифа {$name} не согласуются.");
        }

        return new self($cents, $period, RegionalPrices::validated($regionalPrices, $cents, $name));
    }
}
