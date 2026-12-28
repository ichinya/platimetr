<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Cards\CardWriter;
use App\Domains\Merchants\MerchantCatalog;
use App\Domains\Pricing\PriceHistory;
use App\Models\Product;
use App\Models\ProductPlan;
use App\Parsers\Merchants\BolotoStore;
use App\Parsers\ParserRunner;
use Database\Seeders\CardSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Laratesto\Attribute\RefreshDatabase;
use Testo\Assert;
use Testo\Expect;
use Testo\Test;
use Tests\TestCase;
use UnexpectedValueException;

#[RefreshDatabase]
class CatalogSchemaTest extends TestCase
{
    #[Test]
    public function test_a_service_cannot_have_a_blank_slug(): void
    {
        Expect::exception(UnexpectedValueException::class);
        Product::factory()->create(['slug' => ' ']);
    }

    #[Test]
    public function test_an_annual_plan_requires_its_duration_in_the_slug(): void
    {
        $term = ProductPlan::factory()->make(['name' => 'Pro', 'period' => 'год']);
        $term->slug = 'pro';

        Expect::exception(UnexpectedValueException::class)->withMessageContaining('слаг тарифа');
        $term->save();
    }

    #[Test]
    public function test_offer_cannot_link_a_plan_from_another_service(): void
    {
        $this->seed();
        $link = DB::table('merchant_offer_links')->firstOrFail();
        $otherPlanId = DB::table('product_plans')->where('product_id', '!=', $link->product_id)->value('id');
        Assert::notNull($otherPlanId);

        Expect::exception(QueryException::class)->withMessageContaining('1452 Cannot add or update a child row');
        DB::table('merchant_offer_links')
            ->where('offer_id', $link->offer_id)
            ->where('product_id', $link->product_id)
            ->update(['match_kind' => 'direct', 'plan_id' => $otherPlanId]);
    }

    #[Test]
    public function test_offers_without_a_plan_are_linked_only_to_the_service(): void
    {
        $this->seed();

        $links = DB::table('merchant_offer_links')->whereNull('plan_id');
        Assert::true($links->exists());
        Assert::false($links->where('match_kind', '!=', 'service')->exists());
    }

    #[Test]
    public function test_historical_prices_can_coexist_but_current_price_must_be_unique(): void
    {
        $this->seed();
        $price = (array) DB::table('plan_prices')->whereNull('closed_at')->firstOrFail();
        unset($price['id'], $price['price_type'], $price['open_key']);

        $historicalId = DB::table('plan_prices')->insertGetId([
            ...$price, 'closed_at' => $price['checked_at'], 'amount_minor' => 0,
        ]);
        $this->assertDatabaseHas('plan_prices', ['id' => $historicalId, 'price_type' => 'free']);
        Assert::false(PriceHistory::currentPlanPrices()->where(['id' => $historicalId])->exists());

        Expect::exception(QueryException::class)->withMessageContaining('1062 Duplicate entry');
        DB::table('plan_prices')->insert($price);
    }

    #[Test]
    public function test_only_a_real_price_change_advances_the_last_edit_time(): void
    {
        $plan = ProductPlan::factory()->create(['price_cents' => 900]);
        $this->travel(1)->day();
        $plan->update(['price_usd' => '10.00']);
        $updated = now()->toDateString();
        Assert::same($plan->refresh()->updated_at?->toDateString(), $updated);

        $this->travel(1)->day();
        $plan->update(['price_usd' => '10.00']);

        Assert::same($plan->refresh()->updated_at?->toDateString(), $updated);
    }

    #[Test]
    public function test_a_manual_price_takes_priority_until_it_is_closed(): void
    {
        $this->seed();
        $manual = DB::table('plan_prices')->where('channel', 'manual')->where('currency', 'USD')->firstOrFail();
        $feed = (array) $manual;
        unset($feed['id'], $feed['price_type'], $feed['open_key']);
        $feed['channel'] = 'feed';
        $feed['amount_minor'] = (int) $manual->amount_minor + 100;
        $feedId = DB::table('plan_prices')->insertGetId($feed);

        $current = PriceHistory::currentPlanPrices()->where('term_id', $manual->term_id)
            ->where('currency', $manual->currency)->where('market', $manual->market);
        Assert::same((clone $current)->soleValue('id'), $manual->id);
        $term = ProductPlan::query()->where('id', $manual->term_id)->sole();
        Assert::same($term->price_cents, $manual->amount_minor);
        $term->update(['note' => 'Описание']);
        $this->assertDatabaseHas('plan_prices', ['id' => $feedId, 'closed_at' => null]);
        DB::table('plan_prices')->where('id', $manual->id)->update(['closed_at' => $manual->checked_at]);
        Assert::same($current->soleValue('id'), $feedId);
        Assert::same($term->refresh()->price_cents, $feed['amount_minor']);
    }

    #[Test]
    public function test_catalog_uses_current_method_and_confirmed_prices_instead_of_json_quotes(): void
    {
        $this->seed();
        /** @var object{merchant_id:int,details:string} $row */
        $row = DB::table('merchant_offers')->where('slug', 'chatgpt-pro')->firstOrFail();
        /** @var array<string,mixed> $details */
        $details = json_decode($row->details, true, flags: JSON_THROW_ON_ERROR);
        Assert::same(array_intersect(['priceKop', 'quote', 'title', 'access', 'stock', 'months'], array_keys($details)), []);
        DB::table('merchant_payment_methods')->where('merchant_id', $row->merchant_id)
            ->whereIn('method', ['card', 'sbp'])->whereNull('closed_at')->update(['fee_bps' => 1000]);
        $catalog = app(MerchantCatalog::class)->all()['boloto'];
        $quote = collect($catalog['items'])->firstWhere('slug', 'chatgpt-pro')['quote'] ?? throw new \LogicException('Отсутствует цена предложения.');
        Assert::same($quote['sbp'], 1_664_200);
        Assert::same($quote['card'], 1_727_000);
        Assert::same($catalog['fees']['card'] ?? null, 10);
    }

    #[Test]
    public function test_estimated_replacements_for_closed_prices_are_not_marked_as_confirmed(): void
    {
        $this->seed();
        $merchant = DB::table('merchants')->where('slug', 'boloto')->soleValue('id');
        $offers = DB::table('merchant_offers')->where('merchant_id', $merchant)->select('id');
        DB::table('merchant_offer_prices')->whereIn('offer_id', $offers)->where('method', 'sbp')->update(['closed_at' => now()]);
        DB::table('merchant_payment_methods')->where('merchant_id', $merchant)->where('method', 'sbp')->update(['fee_bps' => 800]);

        $items = collect(app(MerchantCatalog::class)->all()['boloto']['items']);
        $quote = $items->firstWhere('slug', 'chatgpt-pro')['quote'] ?? throw new \LogicException('Отсутствует цена предложения.');

        Assert::same($quote['sbp'], 1_695_600);
        Assert::false($quote['receipt']);
        Assert::false($items->contains('quote.checkout', true));
    }

    #[Test]
    public function test_invalid_json_is_logged_as_a_failure_without_a_snapshot(): void
    {
        $result = app(ParserRunner::class)->check(new BolotoStore, 'admin', '{');
        Assert::same($result['status'], 'failed');
        $this->assertDatabaseHas('parser_runs', [
            'parser_key' => BolotoStore::KEY, 'status' => 'failed', 'snapshot' => null,
        ]);
    }

    #[Test]
    public function test_a_fractional_fee_is_rejected_before_closing_the_current_fee(): void
    {
        $this->seed(CardSeeder::class);
        $fee = DB::table('card_fees')->whereNull('closed_at')->firstOrFail();
        /** @var array<string,int|string> $key */
        $key = array_intersect_key((array) $fee, array_flip(['card_plan_id', 'operation', 'method', 'condition_code', 'currency']));

        Expect::exception(UnexpectedValueException::class);
        try {
            app(PriceHistory::class)->record('card_fees', $key, ['fixed_minor' => 1.5, 'source_id' => (int) $fee->source_id]);
        } finally {
            $this->assertDatabaseHas('card_fees', ['id' => $fee->id, 'closed_at' => null, 'fixed_minor' => $fee->fixed_minor]);
        }
    }

    #[Test]
    public function test_invalid_currency_rolls_back_the_plan_and_preserves_its_current_price(): void
    {
        $plan = ProductPlan::factory()->create(['price_cents' => 900]);
        $plan->price_cents = 1000;
        $plan->regional_prices = ['eur' => 800];

        Expect::exception(UnexpectedValueException::class)->withMessageContaining('Код валюты');
        try {
            $plan->save();
        } finally {
            Assert::same($plan->fresh()?->price_cents, 900);
            $this->assertDatabaseCount('plan_prices', 1);
            $this->assertDatabaseHas('plan_prices', ['term_id' => $plan->id, 'amount_minor' => 900, 'closed_at' => null]);
        }
    }

    #[Test]
    public function test_issue_fee_changes_currency_without_two_open_charges(): void
    {
        $this->seed(CardSeeder::class);
        /** @var object{id:int,source_id:int} $plan */
        $plan = DB::table('card_plans')->firstOrFail();
        $writer = app(CardWriter::class);
        $writer->issue($plan->id, $plan->source_id, 1500, null);
        $writer->issue($plan->id, $plan->source_id, null, 19);

        $fees = DB::table('card_fees')->where(['card_plan_id' => $plan->id, 'operation' => 'issue']);
        Assert::same((clone $fees)->whereNull('closed_at')->soleValue('currency'), 'USD');
        Assert::true($fees->where('currency', 'RUB')->whereNotNull('closed_at')->exists());
    }

    #[Test]
    public function test_a_card_minimum_cannot_exceed_its_maximum(): void
    {
        $this->seed(CardSeeder::class);
        /** @var object{id:int,source_id:int} $plan */
        $plan = DB::table('card_plans')->firstOrFail();

        Expect::exception(UnexpectedValueException::class)->withMessageContaining('Минимальная сумма');
        app(CardWriter::class)->limit($plan->id, $plan->source_id, now()->toDateString(), 'purchase', 'operation', 'USD', 200, 100);
    }

    #[Test]
    public function test_a_zero_merchant_price_does_not_replace_the_current_price(): void
    {
        $this->seed();
        /** @var object{id:int,offer_id:int,method:string,currency:string,source_id:int,amount_minor:int} $price */
        $price = DB::table('merchant_offer_prices')->whereNull('closed_at')->firstOrFail();
        $key = ['offer_id' => $price->offer_id, 'method' => $price->method, 'currency' => $price->currency];

        Expect::exception(UnexpectedValueException::class)->withMessageContaining('Цена предложения');
        try {
            app(PriceHistory::class)->record('merchant_offer_prices', $key, ['amount_minor' => 0, 'source_id' => $price->source_id]);
        } finally {
            $this->assertDatabaseHas('merchant_offer_prices', ['id' => $price->id, 'closed_at' => null, 'amount_minor' => $price->amount_minor]);
        }
    }
}
