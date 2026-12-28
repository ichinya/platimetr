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
use UnexpectedValueException;

/**
 * @implements HasPricingReference<array<string,mixed>,array<string,mixed>>
 * @implements HasSourceComparison<array<string,mixed>>
 *
 * @phpstan-type Restrictions array{
 *     cards: array<string,string>, blocked_countries: list<string>, conditional_countries: list<string>,
 *     blocked_mcc: list<array{code:string,name:string}>
 * }
 * @phpstan-type Terms array{
 *     cards: array<string,array{issue_cents:int,minimum_cents:int,maintenance_cents:?int,verification_required?:bool}>,
 *     purchase: array{cents:int}, transfer: array{bps:int},
 *     sbp: array{bps:int,minimum:int}, crypto: array{bps:int,minimum:int},
 *     rate: array{rub_ten_thousandths:int}, restrictions: Restrictions,
 *     virtual_rules?: array{cash_withdrawal:bool,in_store:bool}
 * }
 */
final class Zarub implements HasPricingReference, HasSourceComparison
{
    public const string ACCEPT = 'text/html';

    public const string REFERENCE_ACCEPT = 'text/html';

    public const string KEY = 'zarub.card-terms';

    public const string SOURCE = 'https://zarub.io/tariffs';

    public const string REFERENCE = 'https://zarub.io/virtualnaya-karta/';

    public const string PHYSICAL = 'https://zarub.io/fizicheskaya-karta/';

    public function key(): string
    {
        return self::KEY;
    }

    public function name(): string
    {
        return 'Zarub · тарифы карт';
    }

    public function productSlug(): string
    {
        return 'zarub';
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
        return [self::SOURCE => self::REFERENCE];
    }

    public function compareSources(SnapshotData $result, SourceDownloader $downloader): ParserResultData
    {
        /** @var Terms $records */
        $records = $result->toRecords();
        try {
            $document = self::document($downloader->download(self::PHYSICAL, self::ACCEPT));
        } catch (UnexpectedValueException) {
            return new ParserResultData($records);
        }

        /** @var Element $heading */
        foreach ($document->querySelectorAll('li.step h3') as $heading) {
            $required = match (self::text($heading)) {
                'Пройдите верификацию' => true,
                'Верификация не требуется' => false,
                default => null,
            };
            if ($required !== null) {
                $records['cards']['physical']['verification_required'] = $required;
                break;
            }
        }

        return new ParserResultData($records);
    }

    public function applyReference(SnapshotData $result, string $reference): ParserResultData
    {
        $records = $result->toRecords();
        $records['virtual_rules'] = self::virtualRules($reference);

        return new ParserResultData($records);
    }

    /** @return ParserResultData<Terms> */
    public function parse(string $snapshot): ParserResultData
    {
        $document = self::document($snapshot);
        $fees = [];
        /** @var Element $tile */
        foreach ($document->querySelectorAll('.tf-fee') as $tile) {
            $label = self::text($tile, 'h3');
            if (isset($fees[$label])) {
                throw new UnexpectedValueException('На странице Zarub повторяется комиссия за одну операцию.');
            }
            $fees[$label] = self::text($tile, '.tile-num');
        }

        return new ParserResultData([
            'cards' => self::cards($document),
            'transfer' => ['bps' => self::percent($fees['Зачисление на баланс карты'] ?? '')],
            'purchase' => ['cents' => self::hundredths($fees['Оплата сервиса или покупки'] ?? '', '/^([\d.,]+) *\$$/D')],
            'sbp' => $this->funding($document, 'sbp'),
            'crypto' => $this->funding($document, 'crypto'),
            'rate' => ['rub_ten_thousandths' => self::usdRate($document)],
            'restrictions' => self::restrictions($document),
        ]);
    }

    /** @return array<string,array{issue_cents:int,minimum_cents:int,maintenance_cents:?int,verification_required?:bool}> */
    private static function cards(HTMLDocument $document): array
    {
        $calculator = self::calculatorCards($document);
        $maintenance = null;
        /** @var Element $tile */
        foreach ($document->querySelectorAll('.tf-hero-facts .tile') as $tile) {
            if (self::text($tile, 'dd') !== 'ежемесячное обслуживание виртуальной и физической карт') {
                continue;
            }

            $maintenance = self::hundredths(self::text($tile, '.tile-num'), '/^([\d.,]+) *\$$/D');
        }
        if ($maintenance === null) {
            throw new UnexpectedValueException('Не определена стоимость обслуживания физической карты Zarub.');
        }

        $cards = [];
        foreach (['virtual', 'apple-pay', 'physical'] as $id) {
            $card = self::requireElement($document, 'article[data-product="'.$id.'"]');
            if (! self::isUsd($card) || ! isset($calculator[$id])) {
                throw new UnexpectedValueException("Проверьте валюту и доступность карты Zarub {$id}.");
            }
            $price = self::hundredths(self::text($card, '.offer-price strong'), '/^([\d.,]+) *\$$/D');
            if ($calculator[$id]['issue_cents'] !== $price) {
                throw new UnexpectedValueException("Цена карты Zarub {$id} в калькуляторе и на витрине различается.");
            }
            self::verifyOffer($card, $id, $calculator[$id]['minimum_cents'], $maintenance);
            $cards[$id] = $calculator[$id] + ['maintenance_cents' => $id === 'apple-pay' ? null : $maintenance];
            /** @var Element $item */
            foreach ($card->querySelectorAll('.offer-checks li') as $item) {
                $required = match (self::text($item)) {
                    'Верификация обязательна', 'Требуется верификация' => true,
                    'Без верификации', 'Верификация не требуется' => false,
                    default => null,
                };
                if ($required !== null) {
                    $cards[$id]['verification_required'] = $required;
                }
            }
        }

        return $cards;
    }

    private static function isUsd(Element $card): bool
    {
        $currency = $card->querySelector('.offer-rows dd');

        return $currency ? self::text($currency) === 'USD' : str_ends_with(self::text($card, '.offer-note'), ' · USD');
    }

    private static function verifyOffer(Element $card, string $id, int $minimum, int $maintenance): void
    {
        $topup = $card->querySelector('.offer-topup');
        if ($topup && self::hundredths(self::text($topup), '/^Первое пополнение от ([\d.,]+) *\$$/uD') !== $minimum) {
            throw new UnexpectedValueException("Первое пополнение карты Zarub {$id} не совпадает с калькулятором.");
        }
        if ($id !== 'virtual') {
            return;
        }

        $checks = self::text($card, '.offer-checks');
        $monthly = self::hundredths($checks, '/Обслуживание *(?:[—–-] *)?([\d.,]+) *\$(?: в месяц|\/мес\.)/u');
        if ($monthly !== $maintenance || (! $topup && self::hundredths($checks, '/Минимальное пополнение *[—–-] *([\d.,]+) *\$/u') !== $minimum)) {
            throw new UnexpectedValueException('Условия виртуальной карты Zarub на странице не совпадают.');
        }
    }

    /** @return array<string,array{issue_cents:int,minimum_cents:int}> */
    private static function calculatorCards(HTMLDocument $document): array
    {
        $cards = [];
        foreach ($document->querySelectorAll('script:not([src])') as $script) {
            $data = str_replace('\"', '"', (string) $script->textContent);
            preg_match_all('/\{[^{}]*"minTopUp"\s*:[^{}]*\}/u', $data, $matches);
            foreach ($matches[0] as $json) {
                /** @var array{id?:string,available?:bool,price?:float|int,minTopUp?:float|int} $item */
                $item = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
                $id = $item['id'] ?? '';
                if ($id === '' || isset($cards[$id]) || ! ($item['available'] ?? false)
                    || ! isset($item['price'], $item['minTopUp']) || $item['price'] < 0 || $item['minTopUp'] <= 0) {
                    throw new UnexpectedValueException('Проверьте форматы карт и суммы в калькуляторе Zarub.');
                }
                $cards[$id] = [
                    'issue_cents' => self::hundredths((string) $item['price'], '/^([\d.]+)$/D'),
                    'minimum_cents' => self::hundredths((string) $item['minTopUp'], '/^([\d.]+)$/D'),
                ];
            }
        }

        return $cards;
    }

    private static function document(string $html): HTMLDocument
    {
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
        if ($document->querySelector('meta[name="robots"][content*="noindex"]')
            && $document->querySelector('body > .gorizontal-vertikal > img')) {
            throw new UnexpectedValueException('Zarub вернул промежуточную страницу без условий карты. Повторите проверку позже.');
        }

        return $document;
    }

    /** @return array{bps:int,minimum:int} */
    private function funding(HTMLDocument $document, string $method): array
    {
        $row = self::requireElement($document, 'article[aria-labelledby="method-'.$method.'"] .topup-way-rate');
        $value = self::text($row, 'strong');
        $currency = $method === 'sbp' ? '₽' : '\$';

        return [
            'bps' => self::percent($method === 'crypto' ? (string) preg_replace('/^от */u', '', $value) : $value),
            'minimum' => self::hundredths(self::text($row, 'span'), '/^комиссия, минимум ([\d.,]+) *'.$currency.'$/uD'),
        ];
    }

    /** @return array{cash_withdrawal:bool,in_store:bool} */
    private static function virtualRules(string $html): array
    {
        $document = self::document($html);
        $descriptions = [];
        /** @var Element $topic */
        foreach ($document->querySelectorAll('.sub-article-topic') as $topic) {
            if (self::text($topic, 'h3') !== 'Ограничения виртуальной зарубежной карты') {
                continue;
            }
            $descriptions[] = self::text($topic, 'p');
        }
        if (count($descriptions) !== 1 || ! preg_match('/^Карта не предназначена для снятия наличных и офлайн[-‑]оплат\./u', $descriptions[0])) {
            throw new UnexpectedValueException('Проверьте условия снятия наличных и оплаты на кассе для виртуальной карты Zarub.');
        }

        return ['cash_withdrawal' => false, 'in_store' => false];
    }

    /** @return Restrictions */
    private static function restrictions(HTMLDocument $document): array
    {
        $block = self::requireElement($document, '#card-restrictions');
        $paragraphs = [];
        /** @var Element $paragraph */
        foreach ($block->querySelectorAll('p') as $paragraph) {
            $paragraphs[] = self::text($paragraph);
        }
        if (count($paragraphs) !== 5 || ! str_contains($paragraphs[0], 'нельзя расплачиваться в магазинах')
            || ! str_contains($paragraphs[2], 'может отклонить оплату на кассе')
            || ! str_contains($paragraphs[4], '(MCC) из списка ниже заблокирована')) {
            throw new UnexpectedValueException('Изменилось описание ограничений Zarub по странам или категориям продавцов.');
        }

        return [
            'cards' => self::restrictedCards($document),
            'blocked_countries' => self::countries($paragraphs[1]),
            'conditional_countries' => self::countries($paragraphs[3]),
            'blocked_mcc' => self::categories($block),
        ];
    }

    /** @return list<string> */
    private static function countries(string $text): array
    {
        $countries = array_map(trim(...), explode(',', $text));
        if (in_array('', $countries, true) || count(array_unique($countries)) !== count($countries)) {
            throw new UnexpectedValueException('Некорректный список стран в ограничениях Zarub.');
        }

        return $countries;
    }

    /** @return list<array{code:string,name:string}> */
    private static function categories(Element $block): array
    {
        $categories = [];
        /** @var Element $row */
        foreach ($block->querySelectorAll('ul li') as $row) {
            if (! preg_match('/^(\d{4}) *[—–-] *(.+)$/uD', self::text($row), $match) || isset($categories[$match[1]])) {
                throw new UnexpectedValueException('Некорректный или повторяющийся код MCC в ограничениях Zarub.');
            }
            $categories[$match[1]] = ['code' => $match[1], 'name' => $match[2]];
        }
        if ($categories === []) {
            throw new UnexpectedValueException('У Zarub отсутствует перечень заблокированных MCC.');
        }
        ksort($categories);

        return array_values($categories);
    }

    private static function requireElement(HTMLDocument|Element $root, string $selector): Element
    {
        $nodes = $root->querySelectorAll($selector);
        $node = $nodes->item(0);
        if ($nodes->length !== 1 || ! $node instanceof Element) {
            throw new UnexpectedValueException('Изменилась структура тарифов Zarub. Проверьте блок '.$selector.'.');
        }

        return $node;
    }

    private static function text(Element $element, ?string $selector = null): string
    {
        $node = $selector === null ? $element : self::requireElement($element, $selector);

        return trim((string) preg_replace('/\s+/u', ' ', (string) $node->textContent));
    }

    /** @return array<string,string> */
    private static function restrictedCards(HTMLDocument $document): array
    {
        $cards = [];
        /** @var Element $card */
        foreach ($document->querySelectorAll('article[data-product]') as $card) {
            if (! $card->querySelector('a[href="#card-restrictions"]')) {
                continue;
            }
            $id = $card->getAttribute('data-product') ?? '';
            $name = self::text($card, 'h3');
            if ($id === '' || $name === '' || isset($cards[$id])) {
                throw new UnexpectedValueException('Не удалось определить карты Zarub с ограничениями.');
            }
            $cards[$id] = $name;
        }

        if ($cards === []) {
            throw new UnexpectedValueException('У Zarub не указано, на какие карты действуют ограничения.');
        }

        return $cards;
    }

    private static function percent(string $text): int
    {
        $bps = self::hundredths($text, '/^([\d.,]+) *%$/D');
        if ($bps >= 10_000) {
            throw new UnexpectedValueException('Недопустимый процент комиссии Zarub.');
        }

        return $bps;
    }

    private static function hundredths(string $text, string $pattern): int
    {
        if (preg_match_all($pattern, $text, $matches) !== 1
            || ! preg_match('/^(\d{1,7})(?:[.,](\d{1,2}))?$/D', $matches[1][0], $parts)) {
            throw new UnexpectedValueException('Не удалось однозначно определить сумму или комиссию Zarub.');
        }

        return PriceValues::hundredths($parts[1], $parts[2] ?? '');
    }

    private static function usdRate(HTMLDocument $document): int
    {
        $rates = [];
        foreach ($document->querySelectorAll('script:not([src])') as $script) {
            $data = str_replace('\"', '"', (string) $script->textContent);
            if (preg_match_all('/"usdRub"\s*:\s*([1-9]\d{0,4}(?:\.\d+)?)\s*[,}]/', $data, $matches)) {
                foreach ($matches[1] as $value) {
                    $rates[] = (int) round((float) $value * 10_000);
                }
            }
        }
        if (count(array_unique($rates)) !== 1) {
            throw new UnexpectedValueException('Нет однозначного курса USD в калькуляторе Zarub.');
        }

        return $rates[0];
    }
}
