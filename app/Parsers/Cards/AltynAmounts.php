<?php

declare(strict_types=1);

namespace App\Parsers\Cards;

use UnexpectedValueException;

final class AltynAmounts
{
    public static function wholeUsd(string $value): int
    {
        if (! preg_match('/^(?:\d{1,9}|\d{1,3}(?: \d{3}){1,2})$/D', $value)) {
            throw new UnexpectedValueException('Неоднозначный лимит карты Алтын.');
        }

        return (int) str_replace(' ', '', $value);
    }

    public static function hundredths(string $value): int
    {
        [$integer, $fraction] = array_pad(explode('.', str_replace([' ', ','], ['', '.'], $value)), 2, '');

        return (int) $integer * 100 + (int) str_pad($fraction, 2, '0');
    }

    public static function rubles(string $value, bool $once = false): int
    {
        $suffix = $once ? ' единоразово' : '';
        if (! preg_match('/^((?:\d{1,7}|\d{1,3}(?: \d{3}){1,2})(?:[.,]\d{1,2})?) ?₽'.$suffix.'$/uD', $value, $matches)) {
            throw new UnexpectedValueException('Не распознана цена выпуска или обслуживания карты Алтын.');
        }

        return self::hundredths($matches[1]);
    }

    public static function percent(string $value, bool $networkFee = false): int
    {
        $suffix = $networkFee ? ' \+ комиссия сети' : '';
        if (! preg_match('/^(\d{1,3}(?:[.,]\d{1,2})?) ?%'.$suffix.'$/uD', $value, $matches)
            || self::hundredths($matches[1]) > 10_000) {
            throw new UnexpectedValueException('Не распознана комиссия из FAQ Алтына.');
        }

        return self::hundredths($matches[1]);
    }

    /** @return array{min_bps: int, max_bps: int} */
    public static function range(string $text, string $prefix): array
    {
        if (! preg_match('/'.$prefix.' (\d{1,2}(?:[.,]\d{1,2})?) ?[–—-] ?(\d{1,2}(?:[.,]\d{1,2})?) ?%/u', $text, $matches)
            || self::hundredths($matches[1]) > self::hundredths($matches[2])) {
            throw new UnexpectedValueException('Не распознана надбавка Алтына для третьей валюты.');
        }

        return ['min_bps' => self::hundredths($matches[1]), 'max_bps' => self::hundredths($matches[2])];
    }
}
