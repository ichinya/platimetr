<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domains\Services\Data\PlanData;
use App\Parsers\Services\ClaudeSubscriptionPricing;
use Testo\Assert;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;
use UnexpectedValueException;

class ClaudeSubscriptionPricingTest
{
    /** @return array<string, mixed> */
    private function snapshot(): array
    {
        $plans = [];
        foreach (['pro_monthly' => 2050, 'pro_annual' => 20_000, 'max_5x_monthly' => 10_000, 'max_20x_monthly' => 20_000, 'team_monthly_per_seat' => 2500] as $key => $price) {
            $plans[$key] = [
                'amount_minor' => $price,
                'currency' => 'USD',
                'interval' => $key === 'pro_annual' ? 'year' : 'month',
            ];
        }

        return ['country' => 'US', 'currency' => 'USD', 'tax_display' => ['show_included' => false], 'plans' => $plans];
    }

    #[Test]
    public function test_it_reads_individual_us_prices_in_minor_units_and_keeps_the_annual_total(): void
    {
        $variants = (new ClaudeSubscriptionPricing)->parse(json_encode($this->snapshot(), JSON_THROW_ON_ERROR))->records;

        Assert::count($variants, 4);
        Assert::same($variants['claude.pro.month']->price->cents, 2050);
        Assert::same($variants['claude.pro.year']->price->cents, 20_000);
        Assert::same($variants['claude.pro.year']->price->interval, 'P1Y');
        Assert::same($variants['claude.max.month']->metadata['source_key'] ?? null, 'max_5x_monthly');
        Assert::same($variants['claude.max.month']->price->cents, 10_000);
        Assert::same($variants['claude.ultra.month']->metadata['source_key'] ?? null, 'max_20x_monthly');
        Assert::same($variants['claude.ultra.month']->price->interval, 'P1M');
        Assert::same($variants['claude.ultra.month']->metadata['tax_behavior'] ?? null, 'checkout');
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function invalidPricing(): array
    {
        return [
            'foreign USD quote' => [['country' => 'CA']],
            'tax-inclusive quote' => [['tax_display' => ['show_included' => true]]],
            'missing plan' => [['plans' => ['pro_monthly' => null]]],
            'mixed currency' => [['plans' => ['max_5x_monthly' => ['currency' => 'EUR']]]],
            'wrong period' => [['plans' => ['pro_annual' => ['interval' => 'month']]]],
            'fractional cent' => [['plans' => ['pro_monthly' => ['amount_minor' => 50.1]]]],
            'zero paid price' => [['plans' => ['max_20x_monthly' => ['amount_minor' => 0]]]],
        ];
    }

    /** @param  array<string, mixed>  $overrides */
    #[Test]
    #[DataProvider('invalidPricing')]
    public function test_it_rejects_ambiguous_prices(array $overrides): void
    {
        $data = array_replace_recursive($this->snapshot(), $overrides);
        Expect::exception(UnexpectedValueException::class);
        (new ClaudeSubscriptionPricing)->parse(json_encode($data, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function test_the_public_page_produces_the_same_prices_as_json(): void
    {
        $parser = new ClaudeSubscriptionPricing;
        $actual = $parser->parseFallback(<<<'HTML'
            <p data-plan="pro_annual" data-plan-field="amount_per_month">$17</p>
            <span data-plan-field="amount_total" data-plan="pro_annual">$200</span>
            <span data-plan="pro_monthly">$20.50</span>
            <p data-plan="max_5x_monthly">$100</p>
            <p data-plan="max_20x_monthly">$200</p>
            <span data-plan="team_monthly_per_seat">$25</span>
            HTML)->records;

        $expected = $parser->parse(json_encode($this->snapshot(), JSON_THROW_ON_ERROR))->records;
        $serialize = static fn (PlanData $plan): array => $plan->toRecord();
        Assert::same(array_map($serialize, $actual), array_map($serialize, $expected));
    }

    #[Test]
    public function test_a_monthly_equivalent_cannot_replace_the_annual_payment(): void
    {
        Expect::exception(UnexpectedValueException::class)->withMessageContaining('pro_annual');
        (new ClaudeSubscriptionPricing)->parseFallback(<<<'HTML'
            <p data-plan="pro_annual" data-plan-field="amount_per_month">$17</p>
            <span data-plan="pro_monthly">$20</span>
            <p data-plan="max_5x_monthly">$100</p>
            <p data-plan="max_20x_monthly">$200</p>
            HTML);
    }

    #[Test]
    public function test_it_does_not_choose_between_duplicate_page_prices(): void
    {
        Expect::exception(UnexpectedValueException::class)->withMessageContaining('Неоднозначная цена');
        (new ClaudeSubscriptionPricing)->parseFallback('<p data-plan="pro_monthly">$20</p><p data-plan="pro_monthly">$21</p>');
    }
}
