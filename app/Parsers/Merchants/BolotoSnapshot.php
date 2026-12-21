<?php

declare(strict_types=1);

namespace App\Parsers\Merchants;

use Illuminate\Support\Carbon;
use UnexpectedValueException;

final class BolotoSnapshot
{
    /**
     * @param  list<string>  $allowed
     * @return array<string,mixed>
     */
    public static function categories(string $snapshot, array $allowed): array
    {
        $categories = json_decode($snapshot, true, 16, JSON_THROW_ON_ERROR);
        if (isset($categories['verified_on'])) {
            if (! is_string($categories['verified_on']) || ! Carbon::hasFormat($categories['verified_on'], 'Y-m-d')) {
                throw new UnexpectedValueException('Укажите дату снимка в формате ГГГГ-ММ-ДД.');
            }
            unset($categories['verified_on']);
        }
        if (! is_array($categories) || ! $categories || array_diff(array_keys($categories), $allowed) !== []) {
            throw new UnexpectedValueException('Ожидается JSON с названиями категорий и кнопками товаров.');
        }

        /** @var array<string,mixed> */
        return $categories;
    }

    /** @param list<array{category:string,title:string,stock:int,priceKop:?int}> $items */
    public static function encode(array $items): string
    {
        $categories = [];
        foreach ($items as $item) {
            $price = $item['priceKop'];
            $amount = $price === null ? '' : number_format($price / 100, $price % 100 ? 2 : 0, ',', '').' ₽ • ';
            $availability = $item['stock'] > 0 ? $item['stock'].' шт' : 'нет в наличии';
            $categories[$item['category']][] = $item['title'].' • '.$amount.$availability;
        }

        return json_encode($categories, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }
}
