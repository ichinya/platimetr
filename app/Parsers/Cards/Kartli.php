<?php

declare(strict_types=1);

namespace App\Parsers\Cards;

use App\Parsers\Support\CardTerms;
use App\Parsers\Support\ParserResultData;
use Dom\Element;
use Dom\HTMLDocument;
use UnexpectedValueException;

/**
 * @phpstan-type Tariff array{
 *     issue_kop:int, months:int, free_reissue:bool, wallets:bool, monthly_limit_cents:int, maintenance_cents:int,
 *     after_year_cents:?int, inactive_cents:int, purchase_cents:int, verification_cents:int, verification_required?:bool,
 *     decline_cents:int, conversion_cents:int, conversion_bps:int
 * }
 * @phpstan-type Funding array{minimum_kop:int,day_kop:int,verified_day_kop:int,month_kop:int,fee_bps:int,refund_bps:int,refund_min_cents:int}
 */
final class Kartli extends CardTerms
{
    public const string ACCEPT = 'text/html';

    public const string KEY = 'kartli.card-terms';

    public const string SOURCE = 'https://kartli.io/tarify/';

    private const array PLANS = [
        'kartli-basic' => 'Для подписок',
        'kartli-travel' => 'Для путешествий',
        'kartli-premium' => 'Premium',
    ];

    /** @param array<string,string> $values
     * @return array{verification_required?:bool}
     */
    private static function verification(array $values): array
    {
        return match ($values['Верификация личности'] ?? $values['Верификация'] ?? null) {
            'Обязательна', 'Требуется', 'Да' => ['verification_required' => true],
            'Не требуется', 'Не нужна', 'Нет' => ['verification_required' => false],
            default => [],
        };
    }

    public function name(): string
    {
        return 'Kartli · тарифы виртуальных карт';
    }

    /** @return ParserResultData<array<string,Tariff|Funding>> */
    public function parse(string $snapshot): ParserResultData
    {
        $document = HTMLDocument::createFromString($snapshot, LIBXML_NOERROR, 'UTF-8');
        $table = self::one($document, 'table:has(th[scope="row"])');
        $headers = [];
        /** @var Element $header */
        foreach ($table->querySelectorAll('thead th') as $header) {
            $headers[] = str_replace(['«', '»'], '', self::text($header));
        }
        if (array_shift($headers) !== 'Условие' || count($headers) !== count(self::PLANS)
            || array_diff(self::PLANS, $headers) !== []) {
            throw new UnexpectedValueException('Изменился состав тарифов Kartli.');
        }

        $columns = [];
        /** @var Element $row */
        foreach ($table->querySelectorAll('tbody tr') as $row) {
            $heading = self::one($row, 'th');
            $label = trim((string) $heading->firstChild?->textContent);
            $cells = $row->querySelectorAll('td');
            if ($cells->length !== count($headers) || $label === '' || isset($columns[$headers[0]][$label])) {
                throw new UnexpectedValueException('Проверьте строки таблицы Kartli.');
            }
            /** @var Element $cell */
            foreach ($cells as $index => $cell) {
                $columns[$headers[$index]][$label] = self::text($cell);
            }
        }

        $records = ['funding' => self::funding($document)];
        foreach (self::PLANS as $slug => $name) {
            $records[$slug] = self::tariff($columns[$name] ?? [], $slug);
        }

        return new ParserResultData($records);
    }

    /**
     * @param  array<string,string>  $values
     * @return Tariff
     */
    private static function tariff(array $values, string $slug): array
    {
        if (! preg_match('/^([1-9]\d?) (?:год|года|лет)$/uD', $values['Срок работы'] ?? '', $years)) {
            throw new UnexpectedValueException('Не указан срок действия карты Kartli.');
        }
        $wallets = match ($values['Apple Pay и Google Pay'] ?? '') {
            'Входят в тариф' => true,
            'Не входят в тариф' => false,
            default => throw new UnexpectedValueException('Изменились условия привязки Kartli.'),
        };
        $inactive = $values['Месяц без покупок'] ?? '';
        $conversion = $values['Оплата не в долларах'] ?? '';
        $conversionBps = $conversion === '0 $' ? 0 : self::amount($conversion, '/\+ ([\d.,]+) *%$/D');
        if ($conversionBps >= 10_000) {
            throw new UnexpectedValueException('Проверьте ставку конвертации Kartli.');
        }

        return [
            ...self::verification($values),
            'issue_kop' => self::positiveAmount($values['Выпуск карты'] ?? '', '/^([\d ]+) (?:руб\.?|₽)$/uD'),
            'months' => (int) $years[1] * 12,
            'free_reissue' => match ($values['После срока'] ?? '') {
                'Бесплатный перевыпуск' => true,
                'Карта закрывается, остаток возвращается' => false,
                default => throw new UnexpectedValueException('Изменились условия перевыпуска Kartli.'),
            },
            'wallets' => $wallets,
            'monthly_limit_cents' => self::positiveAmount($values['Лимит покупок'] ?? '', '/^до ([\d ]+) \$ в месяц$/uD'),
            'inactive_cents' => $inactive === 'Не взимается' ? 0 : self::amount($inactive, '/^([\d.,]+) \$(?: вместе с обслуживанием)?$/uD'),
            'purchase_cents' => self::amount($values['Покупка'] ?? '', '/^([\d.,]+) \$$/D'),
            'verification_cents' => self::amount($values['Проверка карты сервисом'] ?? '', '/^([\d.,]+) \$$/D'),
            'decline_cents' => self::amount($values['Отклонённая операция'] ?? '', '/^([\d.,]+) \$$/D'),
            'conversion_cents' => self::amount($conversion, '/^([\d.,]+) \$(?: \+ [\d.,]+ *%)?$/D'),
            'conversion_bps' => $conversionBps,
        ] + self::maintenance($slug, $values['Обслуживание'] ?? '');
    }

    /** @return array{maintenance_cents:int,after_year_cents:?int} */
    private static function maintenance(string $slug, string $text): array
    {
        if ($slug === 'kartli-travel') {
            return [
                'maintenance_cents' => 0,
                'after_year_cents' => self::amount($text, '/^Первый год 0 ₽, далее ([\d.,]+) \$ в месяц$/uD'),
            ];
        }

        return [
            'maintenance_cents' => $text === '0 ₽' ? 0 : self::amount($text, '/^([\d.,]+) \$ в месяц$/uD'),
            'after_year_cents' => null,
        ];
    }

    /** @return Funding */
    private static function funding(HTMLDocument $document): array
    {
        $note = self::one($document, 'div:has(> table th[scope="row"]) + p');
        if (! str_contains(self::text($note), 'Месяц выпуска карты платой за обслуживание и неактивность не облагается')) {
            throw new UnexpectedValueException('Проверьте плату за месяц выпуска Kartli.');
        }
        $text = self::section($document, 'Пополнение по СБП');
        $refund = self::section($document, 'Закрытие карты');
        if (! str_starts_with($text, 'Отдельной комиссии за пополнение нет.') || ! preg_match('/на тарифе Premium [—–-] 0%/u', $refund)) {
            throw new UnexpectedValueException('Проверьте комиссии за пополнение и возврат остатка Kartli.');
        }
        $limits = [
            'minimum_kop' => self::positiveAmount($text, '/Минимум [—–-] ([\d ]+) ₽/u'),
            'day_kop' => self::positiveAmount($text, '/без подтверждения до ([\d ]+) ₽/u'),
            'verified_day_kop' => self::positiveAmount($text, '/до ([\d ]+) ₽ в сутки после подтверждения/u'),
            'month_kop' => self::positiveAmount($text, '/и ([\d ]+) ₽ в месяц на карту/u'),
            'fee_bps' => 0,
            'refund_bps' => self::amount($refund, '/за возврат остатка [—–-] ([\d.,]+) *%/u'),
            'refund_min_cents' => self::amount($refund, '/но не менее ([\d.,]+) *\$/u'),
        ];
        if ($limits['minimum_kop'] > $limits['day_kop'] || $limits['day_kop'] > $limits['verified_day_kop']
            || $limits['verified_day_kop'] > $limits['month_kop']) {
            throw new UnexpectedValueException('Противоречивые лимиты пополнения Kartli.');
        }

        return $limits;
    }

    private static function section(HTMLDocument $document, string $title): string
    {
        $matches = [];
        /** @var Element $paragraph */
        foreach ($document->querySelectorAll('h3 + p') as $paragraph) {
            $heading = $paragraph->previousElementSibling;
            if ($heading === null || self::text($heading) !== $title) {
                continue;
            }

            $matches[] = self::text($paragraph);
        }
        if (count($matches) !== 1) {
            throw new UnexpectedValueException('Не удалось определить раздел «'.$title.'» на сайте Kartli.');
        }

        return $matches[0];
    }
}
