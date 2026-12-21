<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

abstract class ParserTestCase extends TestCase
{
    protected const PAGE = '/admin/page/parsers';

    protected const CHECK = '/admin/parsers/suno.usage-plans/check';

    protected const ALTYN_CHECK = '/admin/parsers/services/altyn/check';

    protected const CLAUDE_CHECK = '/admin/parsers/claude.subscription-pricing/check';

    protected const CODEX_PAGE = <<<'HTML'
        <script type="application/json" id="classic-page-data">
        {"page":{"slug":"codex/pricing","sections":[{"component":{"chatGPTPricingCards":[
            {"name":"Free","prices":[{"priceToken":"chatgpt.free","description":"в месяц","amount":"0 €"}]},
            {"name":"Plus","prices":[{"priceToken":"chatgpt.plus","description":"в месяц","amount":"23 €"}]},
            {"name":"Go","prices":[{"priceToken":"chatgpt.go","description":" в месяц","amount":"8 €"}]},
            {"name":"Pro","prices":[{"priceToken":"chatgpt.pro.5x","description":"в месяц","amount":"103 €","priceHeader":"От"}]}
        ]}}]}}
        </script>
        HTML;

    protected const CODEX_USD = <<<'MDX'
        <PricingCard name="Free" price="$0" interval="/month"></PricingCard>
        <PricingCard name="Go" price="$8" interval="/month"></PricingCard>
        <PricingCard name="Plus" price="$20" interval="/month"></PricingCard>
        <PricingCard name="Pro" priceEyebrow="From" price="$100" interval="/month">
          - Plans at $100, $200, or $500 USD per month
        </PricingCard>
        <PricingCard name="API Key" price="" interval=""></PricingCard>
        <PricingCard name="Business" price="$20" interval="/ user / month*"></PricingCard>
        MDX;

    protected const CLAUDE_US = <<<'JSON'
        {
            "country":"US","currency":"USD","tax_display":{"show_included":false},
            "plans":{
                "pro_monthly":{"amount_minor":2000,"interval":"month","currency":"USD"},
                "pro_annual":{"amount_minor":20000,"interval":"year","currency":"USD"},
                "max_5x_monthly":{"amount_minor":10000,"interval":"month","currency":"USD"},
                "max_20x_monthly":{"amount_minor":20000,"interval":"month","currency":"USD"}
            }
        }
        JSON;

    protected function setUpLaravel(): void
    {
        Http::preventStrayRequests();
    }

    protected function snapshot(int $monthly = 10): string
    {
        return $this->encodeSnapshot($this->plans($monthly));
    }

    /** @return list<array<string,mixed>> */
    protected function plans(int $monthly): array
    {
        $plans = [];
        foreach (['free' => [0, 0], 'pro' => [$monthly, 96], 'premier' => [30, 288], 'artist' => [120, 1200]] as $key => [$month, $year]) {
            $plans[] = [
                'plan_key' => $key,
                'monthly_price_usd' => $month,
                'annual_price_usd' => $year,
                'prices' => $key === 'free' ? [] : [
                    ['currency' => 'USD', 'period_type' => 'month', 'price' => $month],
                    ['currency' => 'USD', 'period_type' => 'year', 'price' => $year],
                    ['currency' => 'EUR', 'period_type' => 'month', 'price' => 9],
                    ['currency' => 'EUR', 'period_type' => 'year', 'price' => 86.4],
                ],
            ];
        }

        return $plans;
    }

    /** @param list<array<string,mixed>> $plans */
    protected function encodeSnapshot(array $plans): string
    {
        return json_encode([
            'plans' => $plans,
            'metadata' => 'protected raw data',
        ], JSON_THROW_ON_ERROR);
    }
}
