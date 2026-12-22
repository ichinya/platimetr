<?php

declare(strict_types=1);

namespace App\Parsers\Support;

use App\Domains\Services\Data\PlanData;
use App\Domains\Services\Data\PlanPriceData;
use App\Parsers\Contracts\CatalogParser;
use Dom\HTMLDocument;
use Illuminate\Support\Str;
use UnexpectedValueException;

abstract class ServicePricing implements CatalogParser
{
    use HasPricingSource;

    public const string ACCEPT = 'text/html';

    /** @var list<string> */
    protected const array PLANS = [];

    protected const bool FREE = false;

    protected const bool YEARLY = false;

    public function catalogPlanName(string $variant): string
    {
        return $this->variants()[$variant] ?? throw new UnexpectedValueException('Неизвестный тариф '.static::SERVICE.'.');
    }

    /** @return array<string, string> */
    private function variants(): array
    {
        $prefix = $this->productSlug().'.';
        $names = static::FREE ? [$prefix.'free.free' => 'Free'] : [];
        foreach (static::PLANS as $plan) {
            $code = $prefix.Str::slug($plan);
            $names[$code.'.month'] = $plan;
            if (static::YEARLY) {
                $names[$code.'.year'] = $plan.' (год)';
            }
        }

        return $names;
    }

    /** @return iterable<array{string, 'free'|'month'|'year', int}> */
    abstract protected function prices(string $snapshot): iterable;

    /** @return ParserResultData<array<string,PlanData>> */
    final public function parse(string $snapshot): ParserResultData
    {
        $expected = $this->variants();
        $records = [];
        foreach ($this->prices($snapshot) as [$name, $period, $amount]) {
            $key = $this->productSlug().'.'.Str::slug($name).'.'.$period;
            if (! isset($expected[$key]) || isset($records[$key])
                || $amount < 0 || $amount > 99_999_999 || ($amount === 0) !== ($period === 'free')) {
                throw new UnexpectedValueException('Проверьте название, период, сумму и отсутствие дублей в тарифах '.static::SERVICE.'.');
            }
            $records[$key] = new PlanData(
                name: $expected[$key],
                price: new PlanPriceData($amount, match ($period) {
                    'month' => 'P1M',
                    'year' => 'P1Y',
                    'free' => null,
                }),
            );
        }
        $missing = array_diff_key($expected, $records);
        if ($missing !== []) {
            throw new UnexpectedValueException('В ответе '.static::SERVICE.' не найдены тарифы в USD — '.implode(', ', $missing).'.');
        }

        return new ParserResultData($records);
    }

    protected function cents(string $dollars): int
    {
        if (! preg_match('/^(0|[1-9]\d{0,5})(?:\.(\d{1,2}))?$/D', $dollars, $parts)) {
            throw new UnexpectedValueException('Некорректная цена в USD у '.static::SERVICE.'.');
        }

        return (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
    }

    protected function document(string $html): HTMLDocument
    {
        return HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
    }

    protected function text(?string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', $value ?? ''));
    }
}
