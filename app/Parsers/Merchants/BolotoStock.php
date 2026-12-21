<?php

declare(strict_types=1);

namespace App\Parsers\Merchants;

use UnexpectedValueException;

final class BolotoStock
{
    /** @return array{string,?int,int}|null */
    public static function parse(string $category, string $label): ?array
    {
        $label = preg_replace('/\s+/u', ' ', trim($label)) ?? throw new UnexpectedValueException('Некорректная кодировка кнопки.');
        $label = preg_replace('/^[^\p{L}\d]+/u', '', $label) ?? throw new UnexpectedValueException('Некорректная кодировка кнопки.');
        if ($label === 'Назад') {
            return null;
        }

        $parts = preg_split('/\s*[•·]\s*/u', $label);
        $title = $parts[0];
        if (! preg_match('/^[\p{L}\d][\p{L}\d .,+\/()×_-]{0,119}$/uD', $title)) {
            throw new UnexpectedValueException("Проверьте название товара в категории {$category}.");
        }
        if (count($parts) === 2 && mb_strtolower($parts[1]) === 'нет в наличии') {
            $priceKop = null;
            $stock = 0;
        } elseif (count($parts) === 3
            && preg_match('/^(\d{1,8}|\d{1,3}(?: \d{3}){1,2})(?:[,.](\d{1,2}))? ?₽$/uD', $parts[1], $price)
            && preg_match('/^(?:([1-9]\d{0,6}) ?шт\.?|нет в наличии)$/uiD', $parts[2], $quantity)) {
            $priceKop = (int) str_replace(' ', '', $price[1]) * 100 + (int) str_pad($price[2] ?? '', 2, '0');
            $stock = (int) ($quantity[1] ?? 0);
            if ($priceKop <= 0) {
                throw new UnexpectedValueException("Нулевая цена в категории {$category}.");
            }
        } else {
            throw new UnexpectedValueException("Проверьте цену и остаток в категории {$category}.");
        }

        return [$title, $priceKop, $stock];
    }
}
