<?php

declare(strict_types=1);

namespace App\Parsers\Merchants;

use UnexpectedValueException;

final class LachugaOffer
{
    /**
     * @param  array<string,mixed>  $card
     * @return array{string,string,string,list<mixed>}
     */
    public static function read(array $card, mixed $category): array
    {
        $slug = $card['slug'] ?? null;
        $title = $card['name'] ?? null;
        $variants = $card['variants'] ?? null;
        if (! is_string($slug) || ! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)
            || ! is_string($title) || trim($title) === '' || ! is_string($category) || trim($category) === ''
            || ! is_array($variants) || ! array_is_list($variants) || ! $variants) {
            throw new UnexpectedValueException('Проверьте название, адрес и варианты товара Лачуги.');
        }

        return [$slug, $title, $category, $variants];
    }
}
