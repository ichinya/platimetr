<?php

declare(strict_types=1);

namespace App\Parsers\Services;

use App\Domains\Pricing\PriceValues;
use UnexpectedValueException;

final class CodexPrice
{
    /** @return array{currency: string, amount_minor: int} */
    public static function money(mixed $value): array
    {
        if (! is_string($value) || ! preg_match('/^\h*([$€])?\h*(\d{1,8})(?:[.,](\d{1,2}))?\h*([$€])?\h*$/uD', $value, $parts)) {
            throw new UnexpectedValueException('Некорректная сумма или валюта Codex.');
        }

        return [
            'currency' => match ($parts[1].($parts[4] ?? '')) {
                '$' => 'USD',
                '€' => 'EUR',
                default => throw new UnexpectedValueException('Неоднозначная валюта Codex.'),
            },
            'amount_minor' => PriceValues::hundredths($parts[2], $parts[3] ?? ''),
        ];
    }

    public static function validateAmount(string $name, int $amount): void
    {
        if (($name === 'Free') !== ($amount === 0)) {
            throw new UnexpectedValueException("Некорректная цена Codex {$name}.");
        }
    }

    /** @param array<string,mixed> $page */
    public static function verify(string $name, array $page, mixed $raw): int
    {
        $price = self::money($raw);
        $amount = $price['amount_minor'];
        self::validateAmount($name, $amount);
        if ($price['currency'] !== 'USD' || ($page['currency'] === 'USD' && $page['amount_minor'] !== $amount)) {
            throw new UnexpectedValueException("Расхождение цен Codex {$name} в USD.");
        }

        return $amount;
    }
}
