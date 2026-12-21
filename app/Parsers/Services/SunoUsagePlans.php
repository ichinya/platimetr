<?php

declare(strict_types=1);

namespace App\Parsers\Services;

use App\Parsers\Contracts\CatalogParser;
use App\Parsers\Rates\CbrUsdRate;
use UnexpectedValueException;

final class SunoUsagePlans implements CatalogParser
{
    public const SOURCE = 'https://suno.com/a/api/billing/usage-plans';

    private const PLAN_CODES = ['free' => 'free', 'pro' => 'pro', 'premier' => 'premier', 'artist' => 'platinum'];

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
            $key = $plan['plan_key'] ?? null;
            if (! is_string($key) || ! isset(self::PLAN_CODES[$key])) {
                throw new UnexpectedValueException('Новый или неизвестный тариф Suno требует проверки.');
            }

            $code = self::PLAN_CODES[$key];
            $prices = $plan['prices'] ?? null;
            if (! is_array($prices) || ! array_is_list($prices)) {
                throw new UnexpectedValueException("Нет списка цен для {$code}.");
            }

            $byCurrency = [];
            foreach ($prices as $price) {
                $currency = $price['currency'] ?? null;
                if (! is_string($currency) || ! isset(CbrUsdRate::CURRENCIES[$currency])) {
                    continue;
                }

                $period = $price['period_type'] ?? null;
                if (! in_array($period, ['month', 'year'], true) || isset($byCurrency[$currency][$period])) {
                    throw new UnexpectedValueException("Неоднозначный период оплаты для {$code} в {$currency}.");
                }
                $amount = $this->cents($price['price'] ?? null);
                if ($amount === 0) {
                    throw new UnexpectedValueException("Нулевая цена для {$code} в {$currency}.");
                }
                $byCurrency[$currency][$period] = $amount;
            }

            $usd = $byCurrency['USD'] ?? [];
            unset($byCurrency['USD']);
            $month = $this->cents($plan['monthly_price_usd'] ?? null);
            $year = $this->cents($plan['annual_price_usd'] ?? null);
            if ($key === 'free') {
                if ($month !== 0 || $year !== 0 || $prices !== []) {
                    throw new UnexpectedValueException('Изменились условия бесплатного тарифа Suno.');
                }
                $usd = ['free' => 0];
            } elseif ($month === 0 || $year === 0 || ($usd['month'] ?? null) !== $month || ($usd['year'] ?? null) !== $year) {
                throw new UnexpectedValueException("Отсутствуют или расходятся цены USD для {$code}.");
            }

            foreach ($usd as $period => $cents) {
                $variant = "suno.{$code}.{$period}";
                if (isset($variants[$variant])) {
                    throw new UnexpectedValueException("Повтор варианта {$variant}.");
                }

                $regional = [];
                foreach ($byCurrency as $currency => $amounts) {
                    if (isset($amounts[$period])) {
                        $regional[$currency] = $amounts[$period];
                    }
                }
                $variants[$variant] = [
                    'source_key' => $key,
                    'amount_minor' => $cents,
                    'currency' => 'USD',
                    'regional_prices' => $regional ?: null,
                    'period' => match ($period) {
                        'month' => 'P1M',
                        'year' => 'P1Y',
                        'free' => null,
                    },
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

    private function cents(mixed $value): int
    {
        if ((! is_int($value) && ! is_float($value)) || ! is_finite($value)
            || ! preg_match('/^(\d{1,8})(?:\.(\d{1,2}))?$/D', json_encode($value, JSON_THROW_ON_ERROR), $parts)) {
            throw new UnexpectedValueException('Некорректная цена Suno.');
        }

        return (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
    }
}
