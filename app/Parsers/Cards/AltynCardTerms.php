<?php

declare(strict_types=1);

namespace App\Parsers\Cards;

use App\Parsers\Contracts\HasPricingReference;
use App\Parsers\Contracts\HasSourceComparison;
use App\Parsers\Support\SourceDownloader;
use Dom\HTMLDocument;
use JsonException;
use UnexpectedValueException;

final class AltynCardTerms implements HasPricingReference, HasSourceComparison
{
    public const string ACCEPT = 'text/html';

    public const string REFERENCE_ACCEPT = 'text/html';

    public const string SOURCE = 'https://altyn.one/card/';

    public const string REFERENCE = 'https://altyn.one/faq/';

    public const string SECONDARY_SOURCE = 'https://altyn.in/card/';

    public const string SECONDARY_REFERENCE = 'https://altyn.in/faq/';

    public const string ARTICLE = 'https://altyn.one/blog/plastikovaya-dollarovaya-karta-altyn/';

    public function key(): string
    {
        return 'altyn.card-terms';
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

    /** @return array<string, array<string, int|string|null>> */
    public function parse(string $snapshot): array
    {
        $document = HTMLDocument::createFromString($snapshot, LIBXML_NOERROR, 'UTF-8');
        $offer = null;
        $answers = [];
        foreach ($document->querySelectorAll('script[type="application/ld+json"]') as $script) {
            $data = json_decode($script->textContent, true, flags: JSON_THROW_ON_ERROR);
            if (($data['@type'] ?? null) === 'Product' && in_array($data['url'] ?? null, [self::SOURCE, self::SECONDARY_SOURCE], true)) {
                if ($offer !== null || ($data['offers']['priceCurrency'] ?? null) !== 'RUB') {
                    throw new UnexpectedValueException('У Алтына нет однозначной цены выпуска в рублях.');
                }
                $offer = $data['offers'];
            }
            if (($data['@type'] ?? null) === 'FAQPage' && is_array($data['mainEntity'] ?? null)) {
                foreach ($data['mainEntity'] as $question) {
                    $name = $question['name'] ?? null;
                    if (! in_array($name, ['Какие лимиты по карте?', 'По какому курсу списываются деньги?', 'Это безопасно?'], true)) {
                        continue;
                    }
                    if (isset($answers[$name]) || ! is_string($question['acceptedAnswer']['text'] ?? null)) {
                        throw new UnexpectedValueException('Неоднозначный ответ на странице карты Алтына.');
                    }
                    $answers[$name] = $this->text($question['acceptedAnswer']['text']);
                }
            }
        }

        $price = $offer['price'] ?? null;
        if ((! is_string($price) && ! is_int($price)) || ! preg_match('/^\d{1,7}(?:\.\d{1,2})?$/D', (string) $price)) {
            throw new UnexpectedValueException('Не найдена цена выпуска карты Алтын в данных Product.');
        }
        $conversion = $answers['По какому курсу списываются деньги?'] ?? '';
        if (! str_contains($conversion, 'в рублях') || ! str_contains($conversion, 'в момент оплаты')) {
            throw new UnexpectedValueException('Изменились условия списания с рублёвого баланса Алтына.');
        }

        $records = [
            'issue' => ['kopecks' => $this->hundredths((string) $price)],
            'limits' => $this->limits($answers['Какие лимиты по карте?'] ?? ''),
            'third_currency' => $this->range($conversion, 'в третью валюту составляет'),
        ];
        if (preg_match('/работает на базе КБ «([^»]{1,90})» .*?Национального банка Республики Абхазии .*?№\s*(\d+)/u', $answers['Это безопасно?'] ?? '', $bank)) {
            $records['wallet_bank'] = ['name' => $bank[1], 'license' => $bank[2], 'country' => 'Абхазия'];
        }

        return $records;
    }

    public function applyReference(array $records, string $reference): array
    {
        $document = HTMLDocument::createFromString($reference, LIBXML_NOERROR, 'UTF-8');
        $card = $this->rows($document, 'q-usd-card-answer');
        $fees = $this->rows($document, 'q-fees-answer');
        $issue = $this->rubles($card['Выпуск'] ?? '', true);
        $maintenance = $this->rubles($card['Обслуживание'] ?? '');
        $purchase = $this->percent($card['Комиссия за оплату'] ?? '');
        if ($issue !== $records['issue']['kopecks'] || $issue !== $this->rubles($fees['Выпуск карты USD'] ?? '', true)) {
            throw new UnexpectedValueException('Цена выпуска Алтына на странице карты и в FAQ расходится.');
        }
        if ($maintenance !== $this->rubles($fees['Обслуживание карт'] ?? '')
            || $purchase !== $this->percent($fees['Оплата картой и по QR'] ?? '')) {
            throw new UnexpectedValueException('Комиссии Алтына в таблицах карты USD и кошелька расходятся.');
        }

        $country = $card['Страна выпуска'] ?? '';
        if (! preg_match('/^\p{L}[\p{L} -]{1,60}$/uD', $country)) {
            throw new UnexpectedValueException('Не определена страна выпуска карты Алтын.');
        }
        $conversion = $document->querySelector('#q-conversion-answer')?->textContent ?? '';
        $average = $this->range($this->text($conversion), 'в среднем');
        $records['third_currency'] += ['average_min_bps' => $average['min_bps'], 'average_max_bps' => $average['max_bps']];

        $verification = $this->verification($document);
        if ($verification !== []) {
            $records['verification'] = $verification;
        }
        $rubCard = $this->rows($document, 'q-rub-card-answer');
        if (isset($rubCard['Банк-эмитент'])) {
            $records['rub_card'] = ['issuer' => $rubCard['Банк-эмитент'], 'network' => $rubCard['Платежная система'] ?? null];
        }
        $details = $this->cardDetails($document);
        if (isset($card['Банк-эмитент'])) {
            $details['issuer'] = $card['Банк-эмитент'];
        }

        return $records + [
            'card' => ['country' => $country, 'currency' => 'USD', 'balance_currency' => 'RUB'] + $details,
            'maintenance' => ['kopecks' => $maintenance],
            'purchase' => ['bps' => $purchase],
            'topup' => ['bps' => $this->percent($fees['Пополнение кошелька'] ?? '')] + $this->funding($document),
            'withdrawal' => ['bps' => $this->percent($fees['Вывод себе'] ?? '')],
            'transfer' => ['bps' => $this->percent($fees['Перевод другому человеку'] ?? '')],
            'stablecoin_withdrawal' => ['bps' => $this->percent($fees['Вывод в стейблкоинах'] ?? '', true), 'network_fee_extra' => true],
        ];
    }

    public function compareSources(array $records, SourceDownloader $downloader): array
    {
        try {
            $mirror = $this->parse($downloader->download(self::SECONDARY_SOURCE, self::ACCEPT));
            $mirror = $this->applyReference($mirror, $downloader->download(self::SECONDARY_REFERENCE, self::REFERENCE_ACCEPT));
        } catch (UnexpectedValueException|JsonException $exception) {
            throw new UnexpectedValueException('Не удалось сверить карту и FAQ на altyn.in. '.$exception->getMessage(), previous: $exception);
        }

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
                    $differences[] = $label.' — '.$this->display($field, $first).' / '.$this->display($field, $second);
                }
            }
        }
        if ($differences !== []) {
            throw new UnexpectedValueException('Расхождение условий altyn.one / altyn.in. '.implode('. ', $differences).'. Новые условия не опубликованы.');
        }

        $records['comparison'] = ['domains_agree' => true];
        try {
            $article = $downloader->download(self::ARTICLE, self::ACCEPT);
            $limits = $this->articleLimits($article);
            $records['article_limits'] = ['verified' => true, 'agree' => $limits === $records['limits']] + $limits;
        } catch (UnexpectedValueException|JsonException) {
            $records['article_limits'] = ['verified' => false];
        }

        return $records;
    }

    private function display(string $field, mixed $value): string
    {
        if ($value === null) {
            return $field === 'per_day_usd' ? 'без ограничений' : 'нет данных';
        }

        return match ($field) {
            'kopecks' => number_format($value / 100, 2, ',', ' ').' ₽',
            'bps', 'min_bps', 'max_bps', 'average_min_bps', 'average_max_bps' => number_format($value / 100, 2, ',', ' ').'%',
            'per_payment_usd', 'per_day_usd' => number_format($value, 0, ',', ' ').' USD',
            default => json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        };
    }

    /** @return array{per_payment_usd: int, per_day_usd: ?int, per_month_usd?: null} */
    private function limits(string $text): array
    {
        if (preg_match('/^До ([\d ]+) \$ на одну операцию и до ([\d ]+) \$ в сутки\.?$/uD', $text, $values)) {
            $single = $this->wholeUsd($values[1]);
            $daily = $this->wholeUsd($values[2]);
            if ($single === 0 || $daily < $single) {
                throw new UnexpectedValueException('Проверьте соотношение лимитов Алтына.');
            }

            return ['per_payment_usd' => $single, 'per_day_usd' => $daily];
        }
        if (preg_match('/^(?:До )?([\d ]+) \$ на одну операцию, дневного и месячного лимита нет\.(?: Если .*)?$/uD', $text, $values)
            && ($single = $this->wholeUsd($values[1])) > 0) {
            return ['per_payment_usd' => $single, 'per_day_usd' => null, 'per_month_usd' => null];
        }

        throw new UnexpectedValueException('Не удалось определить лимиты Алтына на операцию и на сутки.');
    }

    /** @return array{per_payment_usd: int, per_day_usd: ?int, per_month_usd?: null} */
    private function articleLimits(string $article): array
    {
        $document = HTMLDocument::createFromString($article, LIBXML_NOERROR, 'UTF-8');
        $body = $this->text($document->body?->textContent ?? '');
        if (! str_contains($body, 'у пластиковой карты такие же, как у виртуальной')) {
            throw new UnexpectedValueException('В статье не подтверждено совпадение лимитов виртуальной и пластиковой карт.');
        }
        foreach ($document->querySelectorAll('script[type="application/ld+json"]') as $script) {
            $data = json_decode($script->textContent, true, flags: JSON_THROW_ON_ERROR);
            if (($data['@type'] ?? null) !== 'FAQPage' || ! is_array($data['mainEntity'] ?? null)) {
                continue;
            }
            foreach ($data['mainEntity'] as $question) {
                if (($question['name'] ?? null) !== 'Какой лимит у пластиковой карты Алтына?') {
                    continue;
                }
                $answer = $question['acceptedAnswer']['text'] ?? null;
                if (is_string($answer)) {
                    return $this->limits($this->text($answer));
                }
            }
        }

        throw new UnexpectedValueException('Не найдены лимиты в статье Алтына.');
    }

    private function answer(HTMLDocument $document, string $key): string
    {
        return $this->text($document->querySelector('#q-'.$key.'-answer')?->textContent ?? '');
    }

    /** @return array{required?: bool, methods?: list<string>} */
    private function verification(HTMLDocument $document): array
    {
        $verification = [];
        if (str_starts_with($this->answer($document, 'verification'), 'Верификация обязательна')) {
            $verification['required'] = true;
        }
        foreach ($document->querySelectorAll('#q-verification-answer li') as $option) {
            $text = $this->text($option->textContent);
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
    private function cardDetails(HTMLDocument $document): array
    {
        $details = [];
        if (preg_match('/страну и адрес — смотрите в разделе («[^»]{1,40}» → «[^»]{1,40}»)/iu', $this->answer($document, 'usd-card'), $path)) {
            $details['billing_path'] = $path[1];
        }
        if (str_starts_with($this->answer($document, 'apple-google-pay'), 'Да, карту USD можно привязать к NFC')) {
            $details['nfc'] = true;
        }
        if (str_contains($this->answer($document, 'payment-confirmation-code'), 'по карте USD приходят не по СМС, а в Telegram')) {
            $details['confirmation'] = 'Telegram';
        }

        return $details;
    }

    /** @return array{methods?: list<string>, own_accounts_only?: bool} */
    private function funding(HTMLDocument $document): array
    {
        $text = $this->answer($document, 'top-up');
        $funding = [];
        if (preg_match('/выберите способ: ([^.]+)\./u', $text, $options)) {
            $names = ['переводом из банка по СБП' => 'СБП', 'по банковским реквизитам' => 'Банковские реквизиты', 'в стейблкоинах' => 'Стейблкоины'];
            foreach (preg_split('/, | или | и /u', $options[1]) as $method) {
                if (isset($names[$method])) {
                    $funding['methods'][] = $names[$method];
                }
            }
        }
        if (str_contains($text, 'только с банковских счетов, открытых на ваше имя')) {
            $funding['own_accounts_only'] = true;
        }

        return $funding;
    }

    /** @return array<string, string> */
    private function rows(HTMLDocument $document, string $section): array
    {
        $rows = [];
        foreach ($document->querySelectorAll('#'.$section.' table tr') as $row) {
            $label = $this->text($row->querySelector('th')?->textContent ?? '');
            $value = $this->text($row->querySelector('td')?->textContent ?? '');
            if ($label === '' || $value === '' || isset($rows[$label])) {
                throw new UnexpectedValueException('В таблице Алтына пропущено или продублировано условие.');
            }
            $rows[$label] = $value;
        }

        return $rows;
    }

    private function text(string $value): string
    {
        return trim(preg_replace('/[\s\p{Z}]+/u', ' ', $value));
    }

    private function wholeUsd(string $value): int
    {
        if (! preg_match('/^(?:\d{1,9}|\d{1,3}(?: \d{3}){1,2})$/D', $value)) {
            throw new UnexpectedValueException('Неоднозначный лимит карты Алтын.');
        }

        return (int) str_replace(' ', '', $value);
    }

    private function hundredths(string $value): int
    {
        [$integer, $fraction] = array_pad(explode('.', str_replace([' ', ','], ['', '.'], $value)), 2, '');

        return (int) $integer * 100 + (int) str_pad($fraction, 2, '0');
    }

    private function rubles(string $value, bool $once = false): int
    {
        $suffix = $once ? ' единоразово' : '';
        if (! preg_match('/^((?:\d{1,7}|\d{1,3}(?: \d{3}){1,2})(?:[.,]\d{1,2})?) ?₽'.$suffix.'$/uD', $value, $matches)) {
            throw new UnexpectedValueException('Не распознана цена выпуска или обслуживания карты Алтын.');
        }

        return $this->hundredths($matches[1]);
    }

    private function percent(string $value, bool $networkFee = false): int
    {
        $suffix = $networkFee ? ' \+ комиссия сети' : '';
        if (! preg_match('/^(\d{1,3}(?:[.,]\d{1,2})?) ?%'.$suffix.'$/uD', $value, $matches)
            || $this->hundredths($matches[1]) > 10000) {
            throw new UnexpectedValueException('Не распознана комиссия из FAQ Алтына.');
        }

        return $this->hundredths($matches[1]);
    }

    /** @return array{min_bps: int, max_bps: int} */
    private function range(string $text, string $prefix): array
    {
        if (! preg_match('/'.$prefix.' (\d{1,2}(?:[.,]\d{1,2})?) ?[–—-] ?(\d{1,2}(?:[.,]\d{1,2})?) ?%/u', $text, $matches)
            || $this->hundredths($matches[1]) > $this->hundredths($matches[2])) {
            throw new UnexpectedValueException('Не распознана надбавка Алтына для третьей валюты.');
        }

        return ['min_bps' => $this->hundredths($matches[1]), 'max_bps' => $this->hundredths($matches[2])];
    }
}
