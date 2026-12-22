<?php

declare(strict_types=1);

namespace App\Parsers\Rates;

use App\Parsers\Contracts\Parser;
use App\Parsers\Support\ParserResultData;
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

    /** @return ParserResultData<array<string, array{effective_on: string, nominal: int, rub_ten_thousandths: int}>> */
    public function parse(string $snapshot): ParserResultData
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
        foreach ($xml->Valute ?? [] as $quote) {
            $code = (string) $quote->CharCode;
            if (! isset(self::CURRENCIES[$code])) {
                continue;
            }
            if (isset($rates[$code]) || $quote->CharCode?->count() !== 1 || $quote->NumCode?->count() !== 1
                || (string) $quote->NumCode !== self::CURRENCIES[$code]) {
                throw new UnexpectedValueException("Не удалось проверить курс {$code}.");
            }
            $rates[$code] = CbrQuote::parse($quote, $code, $date);
        }

        if (! isset($rates['USD'])) {
            throw new UnexpectedValueException('Не найден курс доллара США.');
        }

        return new ParserResultData($rates);
    }
}
