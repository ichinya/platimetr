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
        [$price,$answers] = AltynSchema::read($snapshot);
        if (! preg_match('/^\d{1,7}(?:\.\d{1,2})?$/D', $price)) {
            throw new UnexpectedValueException('Не найдена цена выпуска карты Алтын в данных Product.');
        }
        $conversion = $answers['По какому курсу списываются деньги?'] ?? '';
        if (! str_contains($conversion, 'в рублях') || ! str_contains($conversion, 'в момент оплаты')) {
            throw new UnexpectedValueException('Изменились условия списания с рублёвого баланса Алтына.');
        }

        $records = [
            'issue' => ['kopecks' => AltynAmounts::hundredths($price)],
            'limits' => AltynLimits::parse($answers['Какие лимиты по карте?'] ?? ''),
            'third_currency' => AltynAmounts::range($conversion, 'в третью валюту составляет'),
        ];
        if (preg_match('/работает на базе КБ «([^»]{1,90})» .*?Национального банка Республики Абхазии .*?№\s*(\d+)/u', $answers['Это безопасно?'] ?? '', $bank)) {
            $records['wallet_bank'] = ['name' => $bank[1], 'license' => $bank[2], 'country' => 'Абхазия'];
        }

        return $records;
    }

    public function applyReference(array $records, string $reference): array
    {
        $document = HTMLDocument::createFromString($reference, LIBXML_NOERROR, 'UTF-8');
        $card = AltynFaq::rows($document, 'q-usd-card-answer');
        $fees = AltynFaq::rows($document, 'q-fees-answer');
        [$maintenance,$purchase] = AltynFees::verify($card, $fees, $records['issue']['kopecks']);

        $country = $card['Страна выпуска'] ?? '';
        if (! preg_match('/^\p{L}[\p{L} -]{1,60}$/uD', $country)) {
            throw new UnexpectedValueException('Не определена страна выпуска карты Алтын.');
        }
        $conversion = AltynFaq::answer($document, 'conversion');
        $average = AltynAmounts::range($conversion, 'в среднем');
        $records['third_currency'] += ['average_min_bps' => $average['min_bps'], 'average_max_bps' => $average['max_bps']];

        $verification = AltynFeatures::verification($document);
        if ($verification !== []) {
            $records['verification'] = $verification;
        }
        $rubCard = AltynFaq::rows($document, 'q-rub-card-answer');
        if (isset($rubCard['Банк-эмитент'])) {
            $records['rub_card'] = ['issuer' => $rubCard['Банк-эмитент'], 'network' => $rubCard['Платежная система'] ?? null];
        }
        $details = AltynFeatures::cardDetails($document);
        if (isset($card['Банк-эмитент'])) {
            $details['issuer'] = $card['Банк-эмитент'];
        }

        return $records + [
            'card' => ['country' => $country, 'currency' => 'USD', 'balance_currency' => 'RUB'] + $details,
            'maintenance' => ['kopecks' => $maintenance],
            'purchase' => ['bps' => $purchase],
        ] + AltynFees::wallet($fees, $document);
    }

    public function compareSources(array $records, SourceDownloader $downloader): array
    {
        try {
            $mirror = $this->parse($downloader->download(self::SECONDARY_SOURCE, self::ACCEPT));
            $mirror = $this->applyReference($mirror, $downloader->download(self::SECONDARY_REFERENCE, self::REFERENCE_ACCEPT));
        } catch (UnexpectedValueException|JsonException $exception) {
            throw new UnexpectedValueException('Не удалось сверить карту и FAQ на altyn.in. '.$exception->getMessage(), previous: $exception);
        }

        AltynComparison::verify($records, $mirror);

        $records['comparison'] = ['domains_agree' => true];
        try {
            $article = $downloader->download(self::ARTICLE, self::ACCEPT);
            $limits = AltynArticle::limits($article);
            $records['article_limits'] = ['verified' => true, 'agree' => $limits === $records['limits']] + $limits;
        } catch (UnexpectedValueException|JsonException) {
            $records['article_limits'] = ['verified' => false];
        }

        return $records;
    }
}
