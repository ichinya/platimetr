<?php

declare(strict_types=1);

namespace App\Parsers\Rates;

use App\Parsers\Contracts\Parser;
use DateTimeImmutable;
use SimpleXMLElement;
use UnexpectedValueException;

final class CbrUsdRate implements Parser
{
    public const string ACCEPT = 'application/xml';

    public const string SOURCE = 'https://www.cbr.ru/scripts/XML_daily.asp';

    public const string KEY = 'cbr.usd';

    public const array CURRENCIES = [
        'USD' => '840', 'SGD' => '702', 'EUR' => '978', 'GBP' => '826', 'HUF' => '348',
        'DKK' => '208', 'PLN' => '985', 'RON' => '946', 'CZK' => '203', 'SEK' => '752',
    ];

    public function key(): string
    {
        return self::KEY;
    }

    public function name(): string
    {
        return 'Курсы валют · Банк России';
    }

    public function productSlug(): string
    {
        return 'usd-rub';
    }

    public function sourceUrl(): string
    {
        return self::SOURCE.'?date_req='.now('Europe/Moscow')->format('d/m/Y');
    }

    /** @return array<string, array{effective_on: string, nominal: int, rub_ten_thousandths: int}> */
    public function parse(string $snapshot): array
    {
        if (stripos($snapshot, '<!DOCTYPE') !== false) {
            throw new UnexpectedValueException('Неожиданный тип документа в ответе Банка России.');
        }
        $xml = simplexml_load_string($snapshot, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        if ($xml === false || $xml->getName() !== 'ValCurs') {
            throw new UnexpectedValueException('Не удалось прочитать XML с курсами Банка России.');
        }

        $date = (string) $xml['Date'];
        $effective = DateTimeImmutable::createFromFormat('!d.m.Y', $date);
        if (! $effective || $effective->format('d.m.Y') !== $date
            || $effective->format('Y-m-d') > now('Europe/Moscow')->format('Y-m-d')) {
            throw new UnexpectedValueException('Проверьте дату действия курса Банка России.');
        }

        $rates = [];
        foreach ($xml->Valute as $quote) {
            $code = (string) $quote->CharCode;
            if (! isset(self::CURRENCIES[$code])) {
                continue;
            }
            if (isset($rates[$code]) || count($quote->CharCode) !== 1 || count($quote->NumCode) !== 1
                || (string) $quote->NumCode !== self::CURRENCIES[$code]) {
                throw new UnexpectedValueException("Не удалось проверить курс {$code}.");
            }
            $rates[$code] = $this->parseRate($quote, $code, $date);
        }

        if (! isset($rates['USD'])) {
            throw new UnexpectedValueException('Не найден курс доллара США.');
        }

        return $rates;
    }

    /** @return array{effective_on: string, nominal: int, rub_ten_thousandths: int} */
    private function parseRate(SimpleXMLElement $quote, string $code, string $date): array
    {
        $nominal = (string) $quote->Nominal;
        if (count($quote->Nominal) !== 1 || ! preg_match('/^10{0,4}$/D', $nominal)
            || ($code === 'USD' && ((string) $quote['ID'] !== 'R01235' || $nominal !== '1'))) {
            throw new UnexpectedValueException("Проверьте номинал {$code}.");
        }

        if (count($quote->Value) !== 1 || ! preg_match('/^(\d{1,6}),(\d{4})$/D', (string) $quote->Value, $parts)) {
            throw new UnexpectedValueException("Не удалось прочитать курс {$code}.");
        }
        $units = (int) ($parts[1].$parts[2]);
        if ($units === 0) {
            throw new UnexpectedValueException("Банк России вернул нулевой курс {$code}.");
        }

        if (isset($quote->VunitRate)) {
            if (count($quote->VunitRate) !== 1 || ! preg_match('/^(\d{1,6}),(\d{1,8})$/D', (string) $quote->VunitRate, $unit)
                || (int) ($unit[1].str_pad($unit[2], 8, '0')) * (int) $nominal !== $units * 10_000) {
                throw new UnexpectedValueException("Не совпадает курс за единицу {$code}.");
            }
        }

        return ['effective_on' => $date, 'nominal' => (int) $nominal, 'rub_ten_thousandths' => $units];
    }
}
