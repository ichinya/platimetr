<?php

declare(strict_types=1);

namespace App\Parsers\Merchants;

use UnexpectedValueException;

final class LachugaSections
{
    /**
     * @param  list<array<string,mixed>>  $cards
     * @return array<string,string>
     */
    public static function services(array $cards): array
    {
        $services = [];
        foreach ($cards as $card) {
            if (! isset(LachugaCategory::TYPES[$card['topCategorySlug'] ?? '']) || ! is_string($card['categoryName'] ?? null)) {
                continue;
            }

            $services[mb_strtolower(trim($card['categoryName']))] = trim($card['categoryName']);
        }

        return $services;
    }

    /**
     * @param  array<array-key,mixed>  $counts
     * @param  array<string,string>  $seen
     */
    public static function verify(array $counts, array $seen): void
    {
        $actual = array_count_values($seen);
        foreach (array_keys(LachugaCategory::TYPES) as $type) {
            if (($counts[$type] ?? 0) !== ($actual[$type] ?? 0)) {
                throw new UnexpectedValueException('Число товаров не совпадает с данными разделов Лачуги.');
            }
        }
        if (! array_intersect_key($actual, LachugaCategory::TYPES)) {
            throw new UnexpectedValueException('В каталоге Лачуги не найдены подписки.');
        }
    }
}
