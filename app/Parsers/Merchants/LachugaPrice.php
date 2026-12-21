<?php

declare(strict_types=1);

namespace App\Parsers\Merchants;

use UnexpectedValueException;

final class LachugaPrice
{
    /** @return array{bool,?int,?int,?int} */
    public static function read(mixed $variant, string $slug): array
    {
        $price = $variant['priceCents'] ?? null;
        $crypto = $variant['cryptoPriceCents'] ?? null;
        $available = $variant['available'] ?? null;
        $days = $variant['durationDays'] ?? null;
        if (! is_bool($available) || ($days !== null && (! is_int($days) || $days < 1))) {
            throw new UnexpectedValueException("Проверьте срок, наличие и цены Лачуги для {$slug}.");
        }
        if (! $available) {
            return [false, null, null, $days];
        }
        if (! is_int($price) || $price <= 0 || ($crypto !== null && (! is_int($crypto) || $crypto <= 0))) {
            throw new UnexpectedValueException("Проверьте срок, наличие и цены Лачуги для {$slug}.");
        }

        return [$available, $price, $crypto, $days];
    }
}
