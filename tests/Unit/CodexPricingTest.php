<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Parsers\Services\CodexPricing;
use Testo\Assert;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;
use UnexpectedValueException;

class CodexPricingTest
{
    private const PAGE = <<<'HTML'
        <script id="classic-page-data" type="application/json">
        {"page":{"slug":"codex/pricing","sections":[{"component":{"businessRow":{"combinedPricingCards":[]}}},{"component":{
          "chatGPTPricingCards":[
            {"name":"Go","prices":[{"priceToken":"chatgpt.go","description":" в месяц","amount":"8,25 $"}]},
            {"name":"Pro","prices":[{"priceToken":"chatgpt.pro.5x","priceHeader":"От","description":"в месяц","amount":"100 $"}]},
            {"name":"Free","prices":[{"priceToken":"chatgpt.free","description":"в месяц","amount":"0 $"}]},
            {"name":"Plus","prices":[{"priceToken":"chatgpt.plus","description":"в месяц","amount":"20 $"}]}
          ]
        }}]}}
        </script>
        HTML;

    private const REFERENCE = <<<'MDX'
        <PricingCard name="Free" interval="/month" price="$0"></PricingCard>
        <PricingCard name="Plus" price="$20" interval="/month"></PricingCard>
        <PricingCard name="Go" price="$8.25" interval="/month"></PricingCard>
        <PricingCard name="Pro" price="$100" interval="/month">
            - Plans at $100, $200, or
              $500 USD per month
        </PricingCard>
        <PricingCard name="Business" price="$25" interval="/ user / month"></PricingCard>
        MDX;

    #[Test]
    public function test_it_matches_usd_cards_by_name_and_expands_the_individual_pro_tiers(): void
    {
        $parser = new CodexPricing;
        $records = $parser->applyReference($parser->parse(self::PAGE), self::REFERENCE)->records;

        Assert::same(array_keys($records), [
            'chatgpt.free.free', 'chatgpt.go.month', 'chatgpt.plus.month',
            'chatgpt.pro_100.month', 'chatgpt.pro_200.month', 'chatgpt.pro_500.month',
        ]);
        Assert::same($records['chatgpt.free.free']->price->cents, 0);
        Assert::null($records['chatgpt.free.free']->price->interval);
        Assert::same($records['chatgpt.go.month']->price->cents, 825);
        Assert::same($records['chatgpt.pro_200.month']->price->cents, 20_000);
        Assert::same($records['chatgpt.pro_500.month']->price->interval, 'P1M');
    }

    /** @return array<string, array{string, string}> */
    public static function invalidPages(): array
    {
        return [
            'incorrect page' => ['codex/pricing', 'other'],
            'missing data' => ['classic-page-data', 'other-data'],
            'duplicate plan' => ['"Plus"', '"Go"'],
            'missing price' => ['"20 $"', 'null'],
            'unknown currency' => ['20 $', '20'],
            'mixed currencies' => ['20 $', '20 €'],
            'invalid cents' => ['20 $', '20,005 $'],
            'yearly billing' => ['в месяц', 'в год'],
            'changed plan identity' => ['chatgpt.plus', 'chatgpt.team'],
            'free trial replacing a price' => ['20 $', '0 $'],
            'different starting tier' => ['chatgpt.pro.5x', 'chatgpt.pro.20x'],
        ];
    }

    #[Test]
    #[DataProvider('invalidPages')]
    public function test_ambiguous_cards_do_not_produce_prices(string $find, string $replace): void
    {
        Expect::exception(UnexpectedValueException::class);
        (new CodexPricing)->parse(str_replace($find, $replace, self::PAGE));
    }

    /** @return array<string, array{string, string}> */
    public static function invalidReferences(): array
    {
        return [
            'USD mismatch' => ['price="$20"', 'price="$22"'],
            'foreign currency' => ['price="$20"', 'price="€20"'],
            'no Plus price' => ['name="Plus"', 'name="Business"'],
            'seat price' => ['interval="/month"', 'interval="/ user / month"'],
            'duplicate plan' => ['name="Business"', 'name="Plus"'],
            'only minimum price available' => ['Plans at', 'Unknown'],
            'duplicate Pro level' => ['$500 USD', '$200 USD'],
            'inconsistent minimum' => ['Plans at $100', 'Plans at $90'],
        ];
    }

    #[Test]
    #[DataProvider('invalidReferences')]
    public function test_incomplete_or_conflicting_usd_sources_require_review(string $find, string $replace): void
    {
        $parser = new CodexPricing;
        $records = $parser->parse(self::PAGE);
        Expect::exception(UnexpectedValueException::class);
        $parser->applyReference($records, str_replace($find, $replace, self::REFERENCE));
    }
}
