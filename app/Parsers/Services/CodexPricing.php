<?php

declare(strict_types=1);

namespace App\Parsers\Services;

use App\Parsers\Contracts\CatalogParser;
use App\Parsers\Contracts\HasPricingReference;
use Dom\HTMLDocument;
use UnexpectedValueException;

final class CodexPricing implements CatalogParser, HasPricingReference
{
    public const string ACCEPT = 'text/html';

    public const SOURCE = 'https://chatgpt.com/ru-RU/codex/pricing/';

    public const REFERENCE = 'https://learn.chatgpt.com/docs/pricing.md';

    private const TOKENS = [
        'Free' => 'chatgpt.free',
        'Go' => 'chatgpt.go',
        'Plus' => 'chatgpt.plus',
        'Pro' => 'chatgpt.pro.5x',
    ];

    public function key(): string
    {
        return 'codex.pricing';
    }

    public function name(): string
    {
        return 'Тарифы Codex';
    }

    public function productSlug(): string
    {
        return 'chatgpt';
    }

    public function sourceUrl(): string
    {
        return self::SOURCE;
    }

    public function referenceUrl(): string
    {
        return self::REFERENCE;
    }

    public function catalogSource(): array
    {
        return ['name' => 'Тарифы ChatGPT и Codex', 'url' => 'https://learn.chatgpt.com/docs/pricing'];
    }

    public function catalogPlanName(string $variant): string
    {
        if (preg_match('/^chatgpt\.pro_(\d+)\.month$/D', $variant, $matches)) {
            return 'Pro '.$matches[1];
        }

        return match ($variant) {
            'chatgpt.free.free' => 'Free',
            'chatgpt.go.month' => 'Go',
            'chatgpt.plus.month' => 'Plus',
            default => throw new UnexpectedValueException('Неизвестный вариант Codex.'),
        };
    }

    /** @return array<string, array{amount_minor: int, currency: string, is_minimum: bool}> */
    public function parse(string $snapshot): array
    {
        $document = HTMLDocument::createFromString($snapshot, LIBXML_NOERROR, 'UTF-8');
        $scripts = $document->querySelectorAll('script#classic-page-data[type="application/json"]');
        if (count($scripts) !== 1) {
            throw new UnexpectedValueException('На странице Codex не найден однозначный блок данных тарифов.');
        }

        $page = json_decode($scripts->item(0)->textContent, true, flags: JSON_THROW_ON_ERROR)['page'] ?? null;
        if (($page['slug'] ?? null) !== 'codex/pricing' || ! is_array($page['sections'] ?? null)) {
            throw new UnexpectedValueException('Изменилась структура страницы тарифов Codex.');
        }

        $records = [];
        foreach ($page['sections'] as $section) {
            $cards = $section['component']['chatGPTPricingCards'] ?? [];
            if (! is_array($cards)) {
                throw new UnexpectedValueException('Изменилась структура карточек Codex.');
            }

            foreach ($cards as $card) {
                $name = $card['name'] ?? null;
                $prices = $card['prices'] ?? null;
                if (! is_string($name) || ! isset(self::TOKENS[$name]) || isset($records[$name])
                    || ! is_array($prices) || count($prices) !== 1) {
                    throw new UnexpectedValueException('Неизвестный или повторяющийся тариф Codex.');
                }

                $price = $prices[0] ?? null;
                if (($price['priceToken'] ?? null) !== self::TOKENS[$name]
                    || ! is_string($price['description'] ?? null) || trim($price['description']) !== 'в месяц'
                    || ($price['priceHeader'] ?? '') !== ($name === 'Pro' ? 'От' : '')) {
                    throw new UnexpectedValueException("Проверьте условия и период оплаты Codex {$name}.");
                }

                $records[$name] = $this->money($price['amount'] ?? null) + ['is_minimum' => $name === 'Pro'];
                $this->validateAmount($name, $records[$name]['amount_minor']);
            }
        }

        if (count($records) !== count(self::TOKENS) || count(array_unique(array_column($records, 'currency'))) !== 1) {
            throw new UnexpectedValueException('Неполный список тарифов Codex или разные валюты на странице.');
        }

        return $records;
    }

    /**
     * @param  array<string, array<string, mixed>>  $records
     * @return array<string, array<string, mixed>>
     */
    public function applyReference(array $records, string $reference): array
    {
        preg_match_all('~<PricingCard\b([^>]*)>(.*?)</PricingCard>~s', $reference, $cards, PREG_SET_ORDER);
        $variants = [];
        $seen = [];
        foreach ($cards as [, $attributes, $details]) {
            $name = $this->attribute($attributes, 'name');
            if (! isset(self::TOKENS[$name])) {
                continue;
            }

            if (isset($seen[$name]) || $this->attribute($attributes, 'interval') !== '/month') {
                throw new UnexpectedValueException("Неоднозначный тариф Codex {$name} в таблице USD.");
            }
            $seen[$name] = true;

            $price = $this->money($this->attribute($attributes, 'price'));
            $amount = $price['amount_minor'];
            $this->validateAmount($name, $amount);
            if ($price['currency'] !== 'USD' || ($records[$name]['currency'] === 'USD' && $records[$name]['amount_minor'] !== $amount)) {
                throw new UnexpectedValueException("Расхождение цен Codex {$name} в USD.");
            }

            $amounts = $name === 'Pro' ? $this->proAmounts($details, $amount) : [$amount];
            foreach ($amounts as $index => $cents) {
                $code = $name === 'Pro' ? 'pro_'.intdiv($cents, 100) : strtolower($name);
                $free = $name === 'Free';
                $key = 'chatgpt.'.$code.($free ? '.free' : '.month');
                $variants[$key] = [
                    'source_key' => $name === 'Pro' ? $code : self::TOKENS[$name],
                    'amount_minor' => $cents,
                    'currency' => 'USD',
                    'period' => $free ? null : 'P1M',
                    'tax_behavior' => $free ? 'not_applicable' : 'unknown',
                    'page_price' => $index === 0 ? $records[$name] : null,
                ];
            }
        }

        if (count($seen) !== count(self::TOKENS)) {
            throw new UnexpectedValueException('В таблице USD отсутствуют индивидуальные тарифы Codex.');
        }

        ksort($variants);

        return $variants;
    }

    private function attribute(string $attributes, string $key): ?string
    {
        if (preg_match_all('/\s'.preg_quote($key, '/').'="([^"]*)"/', $attributes, $matches) !== 1) {
            return null;
        }

        return $matches[1][0];
    }

    /** @return list<int> */
    private function proAmounts(string $details, int $minimum): array
    {
        $details = preg_replace('/\s+/', ' ', $details);
        if (preg_match_all('/Plans at \$(\d{1,8}), \$(\d{1,8}), or \$(\d{1,8}) USD per month/', $details, $matches, PREG_SET_ORDER) !== 1) {
            throw new UnexpectedValueException('Не удалось определить три уровня Pro в таблице USD.');
        }

        $amounts = array_map(static fn (string $dollars): int => (int) $dollars * 100, array_slice($matches[0], 1));
        sort($amounts);
        if ($amounts[0] !== $minimum || count(array_unique($amounts)) !== 3) {
            throw new UnexpectedValueException('Уровни Pro не согласуются с минимальной ценой.');
        }

        return $amounts;
    }

    /** @return array{currency: string, amount_minor: int} */
    private function money(mixed $value): array
    {
        if (! is_string($value) || ! preg_match('/^\h*([$€])?\h*(\d{1,8})(?:[.,](\d{1,2}))?\h*([$€])?\h*$/uD', $value, $parts)) {
            throw new UnexpectedValueException('Некорректная сумма или валюта Codex.');
        }

        return [
            'currency' => match ($parts[1].($parts[4] ?? '')) {
                '$' => 'USD',
                '€' => 'EUR',
                default => throw new UnexpectedValueException('Неоднозначная валюта Codex.'),
            },
            'amount_minor' => (int) $parts[2] * 100 + (int) str_pad($parts[3] ?? '', 2, '0'),
        ];
    }

    private function validateAmount(string $name, int $amount): void
    {
        if (($name === 'Free') !== ($amount === 0)) {
            throw new UnexpectedValueException("Некорректная цена Codex {$name}.");
        }
    }
}
