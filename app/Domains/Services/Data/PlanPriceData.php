<?php

declare(strict_types=1);

namespace App\Domains\Services\Data;

use App\Domains\Services\RegionalPrices;
use UnexpectedValueException;

final readonly class PlanPriceData
{
    public string $period;

    public bool $hasRegionalField;

    /** @var array<string,int>|null */
    public ?array $regionalPrices;

    /** @param array<string,int>|null $regionalPrices */
    public function __construct(
        public int $cents,
        public ?string $interval,
        ?array $regionalPrices = null,
    ) {
        $this->hasRegionalField = $regionalPrices !== null;
        $this->regionalPrices = $regionalPrices ?: null;
        $this->period = match ($interval) {
            'P1M' => 'месяц',
            'P1Y' => 'год',
            null => 'бессрочно',
            default => throw new UnexpectedValueException('Неизвестный период тарифа.'),
        };
        if ($cents < 0 || $cents > 99_999_999 || ($cents === 0) !== ($interval === null)) {
            throw new UnexpectedValueException('Проверьте цену и период тарифа.');
        }
    }

    /** @param array<string,mixed> $record */
    public static function fromRecord(array $record, string $name): self
    {
        $cents = $record['amount_minor'] ?? null;
        if (($record['currency'] ?? null) !== 'USD' || ! is_int($cents)) {
            throw new UnexpectedValueException("Проверьте сумму в USD для тарифа {$name}.");
        }
        $interval = $record['period'] ?? null;
        if ($interval !== null && ! is_string($interval)) {
            throw new UnexpectedValueException("Неизвестный период тарифа {$name}.");
        }

        $regional = RegionalPrices::validated($record['regional_prices'] ?? null, $cents, $name);

        return new self($cents, $interval, array_key_exists('regional_prices', $record) ? ($regional ?? []) : null);
    }
}
