<?php

declare(strict_types=1);

namespace App\Parsers\Services;

use App\Domains\Services\Data\PlanData;
use App\Domains\Services\Data\PlanPriceData;
use App\Parsers\Contracts\CatalogParser;
use App\Parsers\Contracts\HasHtmlFallback;
use App\Parsers\Support\ParserResultData;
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

    /** @return ParserResultData<array<string, PlanData>> */
    public function parse(string $snapshot): ParserResultData
    {
        $data = json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR);
        if ([$data['country'] ?? null, $data['currency'] ?? null, $data['tax_display']['show_included'] ?? null] !== ['US', 'USD', false]) {
            throw new UnexpectedValueException('Ожидались базовые цены Claude для США в USD без налога.');
        }

        $amounts = [];
        foreach (self::PLANS as $key => [, $interval]) {
            $plan = $data['plans'][$key] ?? null;
            if ([$plan['interval'] ?? null, $plan['currency'] ?? null] !== [$interval, 'USD']) {
                throw new UnexpectedValueException("Проверьте наличие, валюту и период тарифа Claude {$key}.");
            }

            $amounts[$key] = $plan['amount_minor'] ?? null;
        }

        return new ParserResultData($this->variants($amounts));
    }

    /** @return ParserResultData<array<string, PlanData>> */
    public function parseFallback(string $html): ParserResultData
    {
        return new ParserResultData($this->variants(ClaudePricingPage::amounts($html, self::PLANS)));
    }

    /**
     * @param  array<string, mixed>  $amounts
     * @return array<string, PlanData>
     */
    private function variants(array $amounts): array
    {
        $variants = [];
        foreach (self::PLANS as $key => [$variant, $interval]) {
            $amount = $amounts[$key] ?? null;
            if (! is_int($amount) || $amount <= 0 || $amount > 9_999_999_999) {
                throw new UnexpectedValueException("Нет корректной цены Claude для {$key}.");
            }

            $variants[$variant] = new PlanData(
                name: $this->catalogPlanName($variant),
                price: new PlanPriceData($amount, $interval === 'year' ? 'P1Y' : 'P1M'),
                metadata: ['source_key' => $key, 'tax_behavior' => 'checkout'],
            );
        }

        ksort($variants);

        return $variants;
    }
}
