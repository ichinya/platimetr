<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domains\Services\Data\PlanData;
use App\Parsers\Services\SunoUsagePlans;
use Testo\Assert;
use Testo\Expect;
use Testo\Test;
use UnexpectedValueException;

class SunoUsagePlansTest
{
    /** @return array{plans: list<array{plan_key:string,monthly_price_usd:float|int,annual_price_usd:int,prices:list<array{currency:string,period_type:string,price:float|int}>}>} */
    private function snapshot(): array
    {
        $plans = [];
        foreach (['free' => [0, 0], 'artist' => [120, 1200], 'premier' => [30, 288], 'pro' => [10.25, 96]] as $key => [$month, $year]) {
            $plans[] = [
                'plan_key' => $key,
                'monthly_price_usd' => $month,
                'annual_price_usd' => $year,
                'prices' => $key === 'free' ? [] : [
                    ['currency' => 'EUR', 'period_type' => 'month', 'price' => 9],
                    ['currency' => 'USD', 'period_type' => 'year', 'price' => $year],
                    ['currency' => 'USD', 'period_type' => 'month', 'price' => $month],
                ],
            ];
        }

        return ['plans' => $plans];
    }

    #[Test]
    public function test_it_maps_source_keys_and_reads_the_actual_charge_for_each_usd_period(): void
    {
        $variants = (new SunoUsagePlans)->parse(json_encode($this->snapshot(), JSON_THROW_ON_ERROR))->records;

        Assert::count($variants, 7);
        Assert::instanceOf($variants['suno.pro.year'], PlanData::class);
        Assert::same($variants['suno.pro.month']->slug, 'pro');
        Assert::same($variants['suno.pro.year']->slug, 'pro-1y');
        $record = $variants['suno.pro.year']->toRecord();
        Assert::same($record, [
            'slug' => 'pro-1y', 'amount_minor' => 9600, 'currency' => 'USD', 'period' => 'P1Y',
            'regional_prices' => null, 'source_key' => 'pro', 'tax_behavior' => 'checkout',
        ]);
        Assert::same(PlanData::fromRecord('Pro (год)', $record)->toRecord(), $record);
        Assert::same($variants['suno.free.free']->price->cents, 0);
        Assert::null($variants['suno.free.free']->price->interval);
        Assert::same($variants['suno.pro.month']->price->cents, 1025);
        Assert::same($variants['suno.pro.month']->price->regionalPrices, ['EUR' => 900]);
        Assert::null($variants['suno.pro.year']->price->regionalPrices);
        Assert::same($variants['suno.pro.year']->price->cents, 9600);
        Assert::same($variants['suno.platinum.year']->price->cents, 120_000);
        Assert::same($variants['suno.platinum.year']->price->interval, 'P1Y');
        Assert::same($variants['suno.platinum.month']->metadata['source_key'] ?? null, 'artist');
        Assert::same($variants['suno.platinum.month']->metadata['tax_behavior'] ?? null, 'checkout');
    }

    #[Test]
    public function test_a_mismatch_between_the_two_price_fields_requires_review(): void
    {
        $data = $this->snapshot();
        $data['plans'][1]['annual_price_usd'] = 100;

        Expect::exception(UnexpectedValueException::class);
        (new SunoUsagePlans)->parse(json_encode($data, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function test_a_duplicate_usd_price_is_ambiguous_even_if_identical(): void
    {
        $data = $this->snapshot();
        $data['plans'][1]['prices'][] = $data['plans'][1]['prices'][1];

        Expect::exception(UnexpectedValueException::class);
        (new SunoUsagePlans)->parse(json_encode($data, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function test_a_missing_plan_is_not_treated_as_an_updated_catalog(): void
    {
        $data = $this->snapshot();
        array_pop($data['plans']);

        Expect::exception(UnexpectedValueException::class);
        (new SunoUsagePlans)->parse(json_encode($data, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function test_duplicate_prices_in_the_same_local_currency_are_rejected(): void
    {
        $data = $this->snapshot();
        $data['plans'][1]['prices'][] = $data['plans'][1]['prices'][0];

        Expect::exception(UnexpectedValueException::class);
        (new SunoUsagePlans)->parse(json_encode($data, JSON_THROW_ON_ERROR));
    }
}
