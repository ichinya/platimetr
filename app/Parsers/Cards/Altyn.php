<?php

declare(strict_types=1);

namespace App\Parsers\Cards;

use App\Domains\Pricing\PriceValues;
use App\Domains\SnapshotData;
use App\Parsers\Contracts\HasPricingReference;
use App\Parsers\Contracts\HasSourceComparison;
use App\Parsers\Support\ParserResultData;
use App\Parsers\Support\SourceDownloader;
use Dom\Element;
use Dom\HTMLDocument;
use JsonException;
use UnexpectedValueException;

/**
 * @implements HasPricingReference<array<string,mixed>,array<string,mixed>>
 * @implements HasSourceComparison<array<string,mixed>>
 */
final class Altyn implements HasPricingReference, HasSourceComparison
{
    public const string KEY = 'altyn.card-terms';

    public const string ACCEPT = 'text/html';

    public const string REFERENCE_ACCEPT = 'text/html';

    public const string SOURCE = 'https://altyn.one/card/';

    public const string REFERENCE = 'https://altyn.one/faq/';

    public const string SECONDARY_SOURCE = 'https://altyn.in/card/';

    public const string SECONDARY_REFERENCE = 'https://altyn.in/faq/';

    public const string ARTICLE = 'https://altyn.one/blog/plastikovaya-dollarovaya-karta-altyn/';

    public function key(): string
    {
        return self::KEY;
    }

    public function name(): string
    {
        return 'Алтын · условия виртуальной карты USD';
    }

    public function productSlug(): string
    {
        return 'altyn';
    }

    public function sourceUrl(): string
    {
        return self::SOURCE;
    }

    public function referenceUrl(): string
    {
        return self::REFERENCE;
    }

    public function sourcePairs(): array
    {
        return [
            self::SOURCE => self::REFERENCE,
            self::SECONDARY_SOURCE => self::SECONDARY_REFERENCE,
        ];
    }

    /** @return ParserResultData<array<string, array<string, int|string|null>>> */
    public function parse(string $snapshot): ParserResultData
    {
        $document = HTMLDocument::createFromString($snapshot, LIBXML_NOERROR, 'UTF-8');
        [$price, $answers] = self::readSchema($document, [
            'Какие лимиты по карте?', 'По какому курсу списываются деньги?', 'Это безопасно?',
        ]);
        if (! preg_match('/^\d{1,7}(?:\.\d{1,2})?$/D', $price)) {
            throw new UnexpectedValueException('Не найдена цена выпуска карты Алтын в данных Product.');
        }
        $conversion = $answers['По какому курсу списываются деньги?'] ?? '';
        if (! str_contains($conversion, 'в рублях') || ! str_contains($conversion, 'в момент оплаты')) {
            throw new UnexpectedValueException('Изменились условия списания с рублёвого баланса Алтына.');
        }

        $records = [
            'issue' => ['kopecks' => self::hundredths($price)],
            'limits' => self::parseLimits($answers['Какие лимиты по карте?'] ?? ''),
            'third_currency' => self::percentRange($conversion, 'в третью валюту составляет'),
        ];
        if (preg_match('/работает на базе КБ «([^»]{1,90})» .*?Национального банка Республики Абхазии .*?№\s*(\d+)/u', $answers['Это безопасно?'] ?? '', $bank)) {
            $records['wallet_bank'] = ['name' => $bank[1], 'license' => $bank[2], 'country' => 'Абхазия'];
        }

        return new ParserResultData($records);
    }

    /**
     * @param  SnapshotData<array<string,array<string,mixed>>>  $result
     * @return ParserResultData<array<string,array<string,mixed>>>
     */
    public function applyReference(SnapshotData $result, string $reference): ParserResultData
    {
        $records = $result->toRecords();
        $document = HTMLDocument::createFromString($reference, LIBXML_NOERROR, 'UTF-8');
        $card = self::faqRows($document, 'q-usd-card-answer');
        $fees = self::faqRows($document, 'q-fees-answer');
        [$maintenance, $purchase] = self::verifyFees($card, $fees, $records['issue']['kopecks']);

        $country = $card['Страна выпуска'] ?? '';
        if (! preg_match('/^\p{L}[\p{L} -]{1,60}$/uD', $country)) {
            throw new UnexpectedValueException('Не определена страна выпуска карты Алтын.');
        }
        $conversion = self::faqAnswer($document, 'conversion');
        $average = self::percentRange($conversion, 'в среднем');
        $records['third_currency'] += ['average_min_bps' => $average['min_bps'], 'average_max_bps' => $average['max_bps']];

        $verification = self::verification($document);
        if ($verification !== []) {
            $records['verification'] = $verification;
        }
        $rubCard = self::faqRows($document, 'q-rub-card-answer');
        if (isset($rubCard['Банк-эмитент'])) {
            $records['rub_card'] = ['issuer' => $rubCard['Банк-эмитент'], 'network' => $rubCard['Платежная система'] ?? null];
        }
        $details = self::cardDetails($document);
        if (isset($card['Банк-эмитент'])) {
            $details['issuer'] = $card['Банк-эмитент'];
        }

        return new ParserResultData($records + [
            'card' => ['country' => $country, 'currency' => 'USD', 'balance_currency' => 'RUB'] + $details,
            'maintenance' => ['kopecks' => $maintenance],
            'purchase' => ['bps' => $purchase],
        ] + self::walletFees($fees, $document));
    }

    public function compareSources(SnapshotData $result, SourceDownloader $downloader): ParserResultData
    {
        $records = $result->toRecords();
        try {
            $mirror = $this->parse($downloader->download(self::SECONDARY_SOURCE, self::ACCEPT));
            $mirror = $this->applyReference($mirror, $downloader->download(self::SECONDARY_REFERENCE, self::REFERENCE_ACCEPT));
        } catch (UnexpectedValueException|JsonException $exception) {
            throw new UnexpectedValueException('Не удалось сверить карту и FAQ на altyn.in. '.$exception->getMessage(), previous: $exception);
        }

        self::verifyMirror($records, $mirror->records);

        $records['comparison'] = ['domains_agree' => true];
        try {
            $article = $downloader->download(self::ARTICLE, self::ACCEPT);
            $limits = self::articleLimits($article);
            $records['article_limits'] = ['verified' => true, 'agree' => $limits === $records['limits']] + $limits;
        } catch (UnexpectedValueException|JsonException) {
            $records['article_limits'] = ['verified' => false];
        }

        return new ParserResultData($records);
    }

    /**
     * @param  list<string>  $questions
     * @return array{string,array<string,string>}
     */
    private static function readSchema(HTMLDocument $document, array $questions): array
    {
        $offer = null;
        $answers = [];
        foreach ($document->querySelectorAll('script[type="application/ld+json"]') as $script) {
            $data = json_decode((string) $script->textContent, true, flags: JSON_THROW_ON_ERROR);
            $type = $data['@type'] ?? null;
            if ($type === 'Product' && in_array($data['url'] ?? null, [self::SOURCE, self::SECONDARY_SOURCE], true)) {
                if ($offer !== null || ($data['offers']['priceCurrency'] ?? null) !== 'RUB') {
                    throw new UnexpectedValueException('У Алтына нет однозначной цены выпуска в рублях.');
                }
                $offer = $data['offers'];
            }
            if ($type === 'FAQPage' && is_array($data['mainEntity'] ?? null)) {
                $answers = self::collectAnswers($data['mainEntity'], $questions, $answers);
            }
        }
        $price = $offer['price'] ?? null;

        return [is_string($price) || is_int($price) ? (string) $price : '', $answers];
    }

    private static function faqAnswer(HTMLDocument $document, string $key): string
    {
        return self::text($document->querySelector('#q-'.$key.'-answer')?->textContent);
    }

    /** @return array<string, string> */
    private static function faqRows(HTMLDocument $document, string $section): array
    {
        $rows = [];
        /** @var Element $row */
        foreach ($document->querySelectorAll('#'.$section.' table tr') as $row) {
            $label = self::text($row->querySelector('th')?->textContent);
            $value = self::text($row->querySelector('td')?->textContent);
            if ($label === '' || $value === '' || isset($rows[$label])) {
                throw new UnexpectedValueException('В таблице Алтына пропущено или продублировано условие.');
            }
            $rows[$label] = $value;
        }

        return $rows;
    }

    private static function text(?string $value): string
    {
        return trim(preg_replace('/[\s\p{Z}]+/u', ' ', (string) $value));
    }

    /**
     * @param  array<array-key,mixed>  $questions
     * @param  list<string>  $wanted
     * @param  array<string,string>  $answers
     * @return array<string,string>
     */
    private static function collectAnswers(array $questions, array $wanted, array $answers): array
    {
        foreach ($questions as $question) {
            $name = $question['name'] ?? null;
            if (! in_array($name, $wanted, true)) {
                continue;
            }
            if (isset($answers[$name]) || ! is_string($question['acceptedAnswer']['text'] ?? null)) {
                throw new UnexpectedValueException('Неоднозначный ответ на странице карты Алтына.');
            }
            $answers[$name] = self::text($question['acceptedAnswer']['text']);
        }

        return $answers;
    }

    /** @return array{per_payment_usd: int, per_day_usd: ?int, per_month_usd?: null} */
    private static function parseLimits(string $text): array
    {
        if (preg_match('/^До ([\d ]+) \$ на одну операцию и до ([\d ]+) \$ в сутки\.?$/uD', $text, $values)) {
            $single = self::wholeUsd($values[1]);
            $daily = self::wholeUsd($values[2]);
            if ($single === 0 || $daily < $single) {
                throw new UnexpectedValueException('Проверьте соотношение лимитов Алтына.');
            }

            return ['per_payment_usd' => $single, 'per_day_usd' => $daily];
        }
        if (preg_match('/^(?:До )?([\d ]+) \$ на одну операцию, дневного и месячного лимита нет\.(?: Если .*)?$/uD', $text, $values)
            && ($single = self::wholeUsd($values[1])) > 0) {
            return ['per_payment_usd' => $single, 'per_day_usd' => null, 'per_month_usd' => null];
        }

        throw new UnexpectedValueException('Не удалось определить лимиты Алтына на операцию и на сутки.');
    }

    /**
     * @param  array<string,string>  $card
     * @param  array<string,string>  $fees
     * @return array{int,int}
     */
    private static function verifyFees(array $card, array $fees, mixed $expected): array
    {
        $issue = self::rubles($card['Выпуск'] ?? '', suffix: ' единоразово');
        $maintenance = self::rubles($card['Обслуживание'] ?? '');
        $purchase = self::percent($card['Комиссия за оплату'] ?? '');
        if ($issue !== $expected || $issue !== self::rubles($fees['Выпуск карты USD'] ?? '', suffix: ' единоразово')) {
            throw new UnexpectedValueException('Цена выпуска Алтына на странице карты и в FAQ расходится.');
        }
        if ($maintenance !== self::rubles($fees['Обслуживание карт'] ?? '')
            || $purchase !== self::percent($fees['Оплата картой и по QR'] ?? '')) {
            throw new UnexpectedValueException('Комиссии Алтына в таблицах карты USD и кошелька расходятся.');
        }

        return [$maintenance, $purchase];
    }

    /**
     * @param  array<string,string>  $fees
     * @return array<string,array<string,mixed>>
     */
    private static function walletFees(array $fees, HTMLDocument $document): array
    {
        return [
            'topup' => ['bps' => self::percent($fees['Пополнение кошелька'] ?? '')] + self::fundingMethods($document),
            'withdrawal' => ['bps' => self::percent($fees['Вывод себе'] ?? '')],
            'transfer' => ['bps' => self::percent($fees['Перевод другому человеку'] ?? '')],
            'stablecoin_withdrawal' => ['bps' => self::percent($fees['Вывод в стейблкоинах'] ?? '', suffix: ' + комиссия сети'), 'network_fee_extra' => true],
        ];
    }

    /** @return array{required?: bool, methods?: list<string>} */
    private static function verification(HTMLDocument $document): array
    {
        $verification = [];
        $answer = self::faqAnswer($document, 'verification');
        if (preg_match('/^Верификация (обязательна|не обязательна|необязательна|не требуется)(?:[.!:]|$)/u', $answer, $match)) {
            $verification['required'] = $match[1] === 'обязательна';
        }
        foreach ($document->querySelectorAll('#q-verification-answer li') as $option) {
            $text = self::text($option->textContent);
            if (preg_match('/^через Госуслуги — фотографировать паспорт не нужно[;.]*$/iuD', $text)) {
                $verification['methods'][] = 'Госуслуги';
            }
            if (preg_match('/^по документам — понадобится фото паспорта и селфи[;.]*$/iuD', $text)) {
                $verification['methods'][] = 'фото паспорта и селфи';
            }
        }
        if (isset($verification['methods'])) {
            sort($verification['methods']);
        }

        return $verification;
    }

    /** @return array{billing_path?: string, nfc?: bool, confirmation?: string} */
    private static function cardDetails(HTMLDocument $document): array
    {
        $details = [];
        if (preg_match('/страну и адрес — смотрите в разделе («[^»]{1,40}» → «[^»]{1,40}»)/iu', self::faqAnswer($document, 'usd-card'), $path)) {
            $details['billing_path'] = $path[1];
        }
        if (str_starts_with(self::faqAnswer($document, 'apple-google-pay'), 'Да, карту USD можно привязать к NFC')) {
            $details['nfc'] = true;
        }
        if (str_contains(self::faqAnswer($document, 'payment-confirmation-code'), 'по карте USD приходят не по СМС, а в Telegram')) {
            $details['confirmation'] = 'Telegram';
        }

        return $details;
    }

    /** @return array{methods?: list<string>, own_accounts_only?: bool} */
    private static function fundingMethods(HTMLDocument $document): array
    {
        $text = self::faqAnswer($document, 'top-up');
        $funding = [];
        if (preg_match('/выберите способ: ([^.]+)\./u', $text, $options)) {
            $names = ['переводом из банка по СБП' => 'СБП', 'по банковским реквизитам' => 'Банковские реквизиты', 'в стейблкоинах' => 'Стейблкоины'];
            foreach (preg_split('/, | или | и /u', $options[1]) as $method) {
                if (! isset($names[$method])) {
                    continue;
                }

                $funding['methods'][] = $names[$method];
            }
        }
        if (str_contains($text, 'только с банковских счетов, открытых на ваше имя')) {
            $funding['own_accounts_only'] = true;
        }

        return $funding;
    }

    /** @return array{per_payment_usd: int, per_day_usd: ?int, per_month_usd?: null} */
    private static function articleLimits(string $article): array
    {
        $document = HTMLDocument::createFromString($article, LIBXML_NOERROR, 'UTF-8');
        $body = self::text($document->body?->textContent);
        if (! str_contains($body, 'у пластиковой карты такие же, как у виртуальной')) {
            throw new UnexpectedValueException('В статье не подтверждено совпадение лимитов виртуальной и пластиковой карт.');
        }
        $question = 'Какой лимит у пластиковой карты Алтына?';
        [, $answers] = self::readSchema($document, [$question]);
        if (! isset($answers[$question])) {
            throw new UnexpectedValueException('Не найдены лимиты в статье Алтына.');
        }

        return self::parseLimits($answers[$question]);
    }

    /**
     * @param  array<string,array<string,mixed>>  $records
     * @param  array<string,array<string,mixed>>  $mirror
     */
    private static function verifyMirror(array $records, array $mirror): void
    {
        $differences = [];
        foreach (array_keys($records + $mirror) as $group) {
            $primary = $records[$group] ?? [];
            $secondary = $mirror[$group] ?? [];
            foreach (array_keys($primary + $secondary) as $field) {
                $first = $primary[$field] ?? null;
                $second = $secondary[$field] ?? null;
                if ($first !== $second) {
                    $label = match ($group.'.'.$field) {
                        'issue.kopecks' => 'Выпуск',
                        'maintenance.kopecks' => 'Обслуживание',
                        'purchase.bps' => 'Покупка',
                        'topup.bps' => 'Пополнение',
                        'withdrawal.bps' => 'Вывод себе',
                        'transfer.bps' => 'Перевод другому человеку',
                        'stablecoin_withdrawal.bps' => 'Вывод в стейблкоинах',
                        'limits.per_payment_usd' => 'Лимит на операцию',
                        'limits.per_day_usd' => 'Лимит в сутки',
                        'card.country' => 'Страна выпуска',
                        'card.issuer' => 'Эмитент карты USD',
                        'rub_card.issuer' => 'Эмитент карты RUB',
                        'rub_card.network' => 'Платёжная система карты RUB',
                        'verification.required' => 'Обязательная верификация',
                        'verification.methods' => 'Способы подтверждения личности',
                        default => $group.'.'.$field,
                    };
                    $differences[] = $label.' — '.self::displayDifference($field, $first).' / '.self::displayDifference($field, $second);
                }
            }
        }
        if ($differences !== []) {
            throw new UnexpectedValueException('Расхождение условий altyn.one / altyn.in. '.implode('. ', $differences).'. Новые условия не опубликованы.');
        }
    }

    private static function displayDifference(string $field, mixed $value): string
    {
        if ($value === null) {
            return $field === 'per_day_usd' ? 'без ограничений' : 'нет данных';
        }

        if (! is_int($value) && ! is_float($value)) {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }

        return match ($field) {
            'kopecks' => number_format($value / 100, 2, ',', ' ').' ₽',
            'bps', 'min_bps', 'max_bps', 'average_min_bps', 'average_max_bps' => number_format($value / 100, 2, ',', ' ').'%',
            'per_payment_usd', 'per_day_usd' => number_format($value, 0, ',', ' ').' USD',
            default => json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        };
    }

    private static function wholeUsd(string $value): int
    {
        if (! preg_match('/^(?:\d{1,9}|\d{1,3}(?: \d{3}){1,2})$/D', $value)) {
            throw new UnexpectedValueException('Неоднозначный лимит карты Алтын.');
        }

        return (int) str_replace(' ', '', $value);
    }

    private static function hundredths(string $value): int
    {
        [$integer, $fraction] = array_pad(explode('.', str_replace([' ', ','], ['', '.'], $value)), 2, '');

        return PriceValues::hundredths($integer, $fraction);
    }

    private static function rubles(string $value, string $suffix = ''): int
    {
        if (! preg_match('/^((?:\d{1,7}|\d{1,3}(?: \d{3}){1,2})(?:[.,]\d{1,2})?) ?₽'.preg_quote($suffix, '/').'$/uD', $value, $matches)) {
            throw new UnexpectedValueException('Не распознана цена выпуска или обслуживания карты Алтын.');
        }

        return self::hundredths($matches[1]);
    }

    private static function percent(string $value, string $suffix = ''): int
    {
        if (! preg_match('/^(\d{1,3}(?:[.,]\d{1,2})?) ?%'.preg_quote($suffix, '/').'$/uD', $value, $matches)
            || self::hundredths($matches[1]) > 10_000) {
            throw new UnexpectedValueException('Не распознана комиссия из FAQ Алтына.');
        }

        return self::hundredths($matches[1]);
    }

    /** @return array{min_bps: int, max_bps: int} */
    private static function percentRange(string $text, string $prefix): array
    {
        if (! preg_match('/'.$prefix.' (\d{1,2}(?:[.,]\d{1,2})?) ?[–—-] ?(\d{1,2}(?:[.,]\d{1,2})?) ?%/u', $text, $matches)
            || self::hundredths($matches[1]) > self::hundredths($matches[2])) {
            throw new UnexpectedValueException('Не распознана надбавка Алтына для третьей валюты.');
        }

        return ['min_bps' => self::hundredths($matches[1]), 'max_bps' => self::hundredths($matches[2])];
    }
}
