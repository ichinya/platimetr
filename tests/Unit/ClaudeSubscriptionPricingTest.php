<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Parsers\Services\ClaudeSubscriptionPricing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

class ClaudeSubscriptionPricingTest extends TestCase
{
    /** @return array<string, mixed> */
    private function snapshot(): array
    {
        $plans = [];
        foreach (['pro_monthly' => 2050, 'pro_annual' => 20000, 'max_5x_monthly' => 10000, 'max_20x_monthly' => 20000, 'team_monthly_per_seat' => 2500] as $key => $price) {
            $plans[$key] = [
                'amount_minor' => $price,
                'currency' => 'USD',
                'interval' => $key === 'pro_annual' ? 'year' : 'month',
            ];
        }

        return ['country' => 'US', 'currency' => 'USD', 'tax_display' => ['show_included' => false], 'plans' => $plans];
    }

    public function test_it_reads_individual_us_prices_in_minor_units_and_keeps_the_annual_total(): void
    {
        $variants = (new ClaudeSubscriptionPricing)->parse(json_encode($this->snapshot(), JSON_THROW_ON_ERROR));

        $this->assertCount(4, $variants);
        $this->assertSame(2050, $variants['claude.pro.month']['amount_minor']);
        $this->assertSame(20000, $variants['claude.pro.year']['amount_minor']);
        $this->assertSame('P1Y', $variants['claude.pro.year']['period']);
        $this->assertSame('max_5x_monthly', $variants['claude.max.month']['source_key']);
        $this->assertSame(10000, $variants['claude.max.month']['amount_minor']);
        $this->assertSame('max_20x_monthly', $variants['claude.ultra.month']['source_key']);
        $this->assertSame('P1M', $variants['claude.ultra.month']['period']);
        $this->assertSame('checkout', $variants['claude.ultra.month']['tax_behavior']);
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
    #[DataProvider('invalidPricing')]
    public function test_it_rejects_ambiguous_prices(array $overrides): void
    {
        $data = array_replace_recursive($this->snapshot(), $overrides);
        $this->expectException(UnexpectedValueException::class);
        (new ClaudeSubscriptionPricing)->parse(json_encode($data, JSON_THROW_ON_ERROR));
    }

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
            HTML);

        $this->assertSame($parser->parse(json_encode($this->snapshot(), JSON_THROW_ON_ERROR)), $actual);
    }

    public function test_a_monthly_equivalent_cannot_replace_the_annual_payment(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('pro_annual');
        (new ClaudeSubscriptionPricing)->parseFallback(<<<'HTML'
            <p data-plan="pro_annual" data-plan-field="amount_per_month">$17</p>
            <span data-plan="pro_monthly">$20</span>
            <p data-plan="max_5x_monthly">$100</p>
            <p data-plan="max_20x_monthly">$200</p>
            HTML);
    }

    public function test_it_does_not_choose_between_duplicate_page_prices(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('Неоднозначная цена');
        (new ClaudeSubscriptionPricing)->parseFallback('<p data-plan="pro_monthly">$20</p><p data-plan="pro_monthly">$21</p>');
    }
}
