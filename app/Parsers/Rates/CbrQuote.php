<?php

declare(strict_types=1);

namespace App\Parsers\Rates;

use SimpleXMLElement;
use UnexpectedValueException;

final class CbrQuote
{
    /** @return array{effective_on: string, nominal: int, rub_ten_thousandths: int} */
    public static function parse(SimpleXMLElement $quote, string $code, string $date): array
    {
        $nominal = (string) $quote->Nominal;
        if ($quote->Nominal?->count() !== 1 || ! preg_match('/^10{0,4}$/D', $nominal)
            || ($code === 'USD' && ((string) $quote['ID'] !== 'R01235' || $nominal !== '1'))) {
            throw new UnexpectedValueException("Проверьте номинал {$code}.");
        }

        if ($quote->Value?->count() !== 1 || ! preg_match('/^(\d{1,6}),(\d{4})$/D', (string) $quote->Value, $parts)) {
            throw new UnexpectedValueException("Не удалось прочитать курс {$code}.");
        }
        $units = (int) ($parts[1].$parts[2]);
        if ($units === 0) {
            throw new UnexpectedValueException("Банк России вернул нулевой курс {$code}.");
        }

        if (($quote->VunitRate?->count() ?? 0) > 0) {
            if ($quote->VunitRate?->count() !== 1 || ! preg_match('/^(\d{1,6}),(\d{1,8})$/D', (string) $quote->VunitRate, $unit)
                || (int) ($unit[1].str_pad($unit[2], 8, '0')) * (int) $nominal !== $units * 10_000) {
                throw new UnexpectedValueException("Не совпадает курс за единицу {$code}.");
            }
        }

        return ['effective_on' => $date, 'nominal' => (int) $nominal, 'rub_ten_thousandths' => $units];
    }
}
