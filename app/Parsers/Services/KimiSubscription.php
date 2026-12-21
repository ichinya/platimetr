<?php

declare(strict_types=1);

namespace App\Parsers\Services;

use UnexpectedValueException;

final class KimiSubscription
{
    /**
     * @param  array<array-key,mixed>  $item
     * @return array{string,'month'|'year'|'free',array<array-key,mixed>}
     */
    public static function read(array $item): array
    {
        $cycle = $item['billingCycle'] ?? [];
        if (($cycle['duration'] ?? null) !== 1 || ! is_string($item['title'] ?? null) || ! is_array($item['amounts'] ?? null)) {
            throw new UnexpectedValueException('Изменились условия или период подписки Kimi.');
        }
        $period = match ($cycle['timeUnit'] ?? null) {
            'TIME_UNIT_MONTH' => $item['title'] === 'Free' ? 'free' : 'month',
            'TIME_UNIT_YEAR' => 'year',
            default => throw new UnexpectedValueException('Неизвестный период Kimi.'),
        };

        return [$item['title'], $period, $item['amounts']];
    }
}
