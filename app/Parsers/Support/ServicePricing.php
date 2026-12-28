<?php

declare(strict_types=1);

namespace App\Parsers\Support;

use App\Domains\Pricing\PriceValues;
use App\Domains\Services\Data\PlanData;
use App\Domains\Services\Data\PlanPriceData;
use App\Parsers\Contracts\CatalogParser;
use Dom\Element;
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

    /** @return iterable<array{string,'free'|'month'|'year',int}> */
    protected function tablePrices(HTMLDocument $page, string $monthlyHeading, string $nextHeading): iterable
    {
        $hasAnnual = $nextHeading === 'Annual';
        /** @var Element $table */
        foreach ($page->querySelectorAll('table') as $table) {
            $columns = $table->querySelectorAll('thead th');
            if ($columns->item(1)?->textContent !== $monthlyHeading || $columns->item(2)?->textContent !== $nextHeading) {
                continue;
            }

            /** @var Element $row */
            foreach ($table->querySelectorAll('tbody tr') as $row) {
                $cells = $row->querySelectorAll('td');
                $name = $cells->item(0)?->textContent;
                $month = $cells->item(1)->textContent ?? '';
                $year = $cells->item(2)->textContent ?? '';
                if ($name === 'Free' && $month === '$0' && (! $hasAnnual || $year === '$0')) {
                    yield ['Free', 'free', 0];

                    continue;
                }
                if (! in_array($name, static::PLANS, true) || ! preg_match('~^\$([\d.]+)/mo$~D', $month, $monthly)) {
                    continue;
                }
                yield [$name, 'month', $this->cents($monthly[1])];
                if ($hasAnnual && preg_match('~^\$([\d.]+)/yr(?: \(\$[\d.]+/mo\))?$~D', $year, $annual)) {
                    yield [$name, 'year', $this->cents($annual[1])];
                }
            }
        }
    }

    protected function cents(string $dollars): int
    {
        if (! preg_match('/^(0|[1-9]\d{0,5})(?:\.(\d{1,2}))?$/D', $dollars, $parts)) {
            throw new UnexpectedValueException('Некорректная цена в USD у '.static::SERVICE.'.');
        }

        return PriceValues::hundredths($parts[1], $parts[2] ?? '');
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
