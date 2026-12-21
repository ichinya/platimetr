<?php

declare(strict_types=1);

namespace App\Parsers\Services;

use App\Parsers\Contracts\CatalogParser;
use UnexpectedValueException;

final class SunoUsagePlans implements CatalogParser
{
    public const SOURCE = 'https://suno.com/a/api/billing/usage-plans';

    private const PLAN_CODES = ['free' => 'free', 'pro' => 'pro', 'premier' => 'premier', 'artist' => 'platinum'];

    private const array PERIODS = ['month' => 'P1M', 'year' => 'P1Y', 'free' => null];

    public function key(): string
    {
        return 'suno.usage-plans';
    }

    public function name(): string
    {
        return 'Тарифы Suno';
    }

    public function productSlug(): string
    {
        return 'suno';
    }

    public function sourceUrl(): string
    {
        return self::SOURCE;
    }

    public function catalogSource(): array
    {
        return ['name' => 'Официальные тарифы Suno', 'url' => 'https://suno.com/pricing'];
    }

    public function catalogPlanName(string $variant): string
    {
        return match ($variant) {
            'suno.free.free' => 'Free',
            'suno.pro.month' => 'Pro',
            'suno.pro.year' => 'Pro (год)',
            'suno.premier.month' => 'Premier',
            'suno.premier.year' => 'Premier (год)',
            'suno.platinum.month' => 'Platinum',
            'suno.platinum.year' => 'Platinum (год)',
            default => throw new UnexpectedValueException('Неизвестный вариант Suno.'),
        };
    }

    /**
     * @return array<string, array{source_key: string, amount_minor: int, currency: string, period: ?string, tax_behavior: string, regional_prices: ?array<string, int>}>
     */
    public function parse(string $json): array
    {
        $payload = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $plans = $payload['plans'] ?? null;
        if (! is_array($plans) || ! array_is_list($plans)) {
            throw new UnexpectedValueException('Suno не вернул список тарифов.');
        }

        $variants = [];
        foreach ($plans as $plan) {
            if (! is_array($plan)) {
                throw new UnexpectedValueException('Некорректный тариф Suno.');
            }
            $key = $plan['plan_key'] ?? null;
            if (! is_string($key) || ! isset(self::PLAN_CODES[$key])) {
                throw new UnexpectedValueException('Новый или неизвестный тариф Suno требует проверки.');
            }

            $code = self::PLAN_CODES[$key];
            $byCurrency = SunoRegionalPrices::byCurrency($plan['prices'] ?? null, $code);
            $usd = SunoUsdPrices::verify($plan, $key, $code, $byCurrency['USD'] ?? []);
            unset($byCurrency['USD']);
            foreach ($usd as $period => $cents) {
                $variant = "suno.{$code}.{$period}";
                if (isset($variants[$variant])) {
                    throw new UnexpectedValueException("Повтор варианта {$variant}.");
                }

                $regional = SunoRegionalPrices::forPeriod($byCurrency, $period);
                $variants[$variant] = [
                    'source_key' => $key,
                    'amount_minor' => $cents,
                    'currency' => 'USD',
                    'regional_prices' => $regional ?: null,
                    'period' => self::PERIODS[$period],
                    'tax_behavior' => $key === 'free' ? 'not_applicable' : 'checkout',
                ];
            }
        }

        if (count($variants) !== count(self::PLAN_CODES) * 2 - 1) {
            throw new UnexpectedValueException('В ответе Suno отсутствуют ожидаемые тарифы.');
        }

        ksort($variants);

        return $variants;
    }
}
