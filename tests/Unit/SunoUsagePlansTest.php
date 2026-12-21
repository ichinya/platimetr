<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Parsers\Services\SunoUsagePlans;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

class SunoUsagePlansTest extends TestCase
{
    /** @return array{plans: list<array<string, mixed>>} */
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

    public function test_it_maps_source_keys_and_reads_the_actual_charge_for_each_usd_period(): void
    {
        $variants = (new SunoUsagePlans)->parse(json_encode($this->snapshot(), JSON_THROW_ON_ERROR));

        $this->assertCount(7, $variants);
        $this->assertSame(0, $variants['suno.free.free']['amount_minor']);
        $this->assertNull($variants['suno.free.free']['period']);
        $this->assertSame(1025, $variants['suno.pro.month']['amount_minor']);
        $this->assertSame(['EUR' => 900], $variants['suno.pro.month']['regional_prices']);
        $this->assertNull($variants['suno.pro.year']['regional_prices']);
        $this->assertSame(9600, $variants['suno.pro.year']['amount_minor']);
        $this->assertSame(120000, $variants['suno.platinum.year']['amount_minor']);
        $this->assertSame('P1Y', $variants['suno.platinum.year']['period']);
        $this->assertSame('artist', $variants['suno.platinum.month']['source_key']);
        $this->assertSame('checkout', $variants['suno.platinum.month']['tax_behavior']);
    }

    public function test_a_mismatch_between_the_two_price_fields_requires_review(): void
    {
        $data = $this->snapshot();
        $data['plans'][1]['annual_price_usd'] = 100;

        $this->expectException(UnexpectedValueException::class);
        (new SunoUsagePlans)->parse(json_encode($data, JSON_THROW_ON_ERROR));
    }

    public function test_a_duplicate_usd_price_is_ambiguous_even_if_identical(): void
    {
        $data = $this->snapshot();
        $data['plans'][1]['prices'][] = $data['plans'][1]['prices'][1];

        $this->expectException(UnexpectedValueException::class);
        (new SunoUsagePlans)->parse(json_encode($data, JSON_THROW_ON_ERROR));
    }

    public function test_a_missing_plan_is_not_treated_as_an_updated_catalog(): void
    {
        $data = $this->snapshot();
        array_pop($data['plans']);

        $this->expectException(UnexpectedValueException::class);
        (new SunoUsagePlans)->parse(json_encode($data, JSON_THROW_ON_ERROR));
    }

    public function test_duplicate_prices_in_the_same_local_currency_are_rejected(): void
    {
        $data = $this->snapshot();
        $data['plans'][1]['prices'][] = $data['plans'][1]['prices'][0];

        $this->expectException(UnexpectedValueException::class);
        (new SunoUsagePlans)->parse(json_encode($data, JSON_THROW_ON_ERROR));
    }
}
