<?php

declare(strict_types=1);

namespace App\Parsers\Services;

use App\Parsers\Contracts\CatalogParser;
use App\Parsers\Contracts\HasHtmlFallback;
use Dom\HTMLDocument;
use UnexpectedValueException;

final class ClaudeSubscriptionPricing implements CatalogParser, HasHtmlFallback
{
    public const SOURCE = 'https://claude.ai/api/billing/subscription_pricing?country=US';

    public const PRICING_PAGE = 'https://claude.com/pricing';

    private const PLANS = [
        'pro_monthly' => ['claude.pro.month', 'month'],
        'pro_annual' => ['claude.pro.year', 'year'],
        'max_5x_monthly' => ['claude.max.month', 'month'],
        'max_20x_monthly' => ['claude.ultra.month', 'month'],
    ];

    public function key(): string
    {
        return 'claude.subscription-pricing';
    }

    public function name(): string
    {
        return 'Тарифы Claude';
    }

    public function productSlug(): string
    {
        return 'claude';
    }

    public function sourceUrl(): string
    {
        return self::SOURCE;
    }

    public function fallbackUrl(): string
    {
        return self::PRICING_PAGE;
    }

    public function catalogSource(): array
    {
        return ['name' => 'Официальные тарифы Claude', 'url' => self::PRICING_PAGE];
    }

    public function catalogPlanName(string $variant): string
    {
        return match ($variant) {
            'claude.pro.month' => 'Pro',
            'claude.pro.year' => 'Pro (год)',
            'claude.max.month' => 'Max',
            'claude.ultra.month' => 'Ultra',
            default => throw new UnexpectedValueException('Неизвестный вариант Claude.'),
        };
    }

    /** @return array<string, array<string, int|string>> */
    public function parse(string $snapshot): array
    {
        $data = json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR);
        if (($data['country'] ?? null) !== 'US' || ($data['currency'] ?? null) !== 'USD'
            || ($data['tax_display']['show_included'] ?? null) !== false) {
            throw new UnexpectedValueException('Ожидались базовые цены Claude для США в USD без налога.');
        }

        $amounts = [];
        foreach (self::PLANS as $key => [, $interval]) {
            $plan = $data['plans'][$key] ?? null;
            if (($plan['interval'] ?? null) !== $interval || ($plan['currency'] ?? null) !== 'USD') {
                throw new UnexpectedValueException("Проверьте наличие, валюту и период тарифа Claude {$key}.");
            }

            $amounts[$key] = $plan['amount_minor'] ?? null;
        }

        return $this->variants($amounts);
    }

    /** @return array<string, array<string, int|string>> */
    public function parseFallback(string $html): array
    {
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
        $amounts = [];
        foreach ($document->querySelectorAll('[data-plan]') as $element) {
            $key = $element->getAttribute('data-plan');
            $field = $element->getAttribute('data-plan-field') ?? 'amount';
            if (! isset(self::PLANS[$key]) || $field === 'amount_per_month') {
                continue;
            }

            if (isset($amounts[$key]) || ! in_array($field, ['amount', 'amount_total'], true)
                || ! preg_match('/^\$(\d{1,8})(?:\.(\d{1,2}))?$/D', trim($element->textContent), $parts)) {
                throw new UnexpectedValueException("Неоднозначная цена на странице Claude для {$key}.");
            }

            $amounts[$key] = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
        }

        return $this->variants($amounts);
    }

    /**
     * @param  array<string, mixed>  $amounts
     * @return array<string, array{source_key: string, amount_minor: int, currency: string, period: string, tax_behavior: string}>
     */
    private function variants(array $amounts): array
    {
        $variants = [];
        foreach (self::PLANS as $key => [$variant, $interval]) {
            $amount = $amounts[$key] ?? null;
            if (! is_int($amount) || $amount <= 0 || $amount > 9999999999) {
                throw new UnexpectedValueException("Нет корректной цены Claude для {$key}.");
            }

            $variants[$variant] = [
                'source_key' => $key,
                'amount_minor' => $amount,
                'currency' => 'USD',
                'period' => $interval === 'year' ? 'P1Y' : 'P1M',
                'tax_behavior' => 'checkout',
            ];
        }

        ksort($variants);

        return $variants;
    }
}
