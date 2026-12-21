<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Cards\CardWriter;
use App\Domains\Pricing\PriceHistory;
use App\Models\Product;
use App\Models\ProductPlan;
use App\Parsers\Merchants\BolotoStore;
use App\Parsers\ParserRunner;
use Database\Seeders\CardSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use UnexpectedValueException;

class CatalogSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_service_cannot_have_a_blank_slug(): void
    {
        $this->expectException(UnexpectedValueException::class);
        Product::factory()->create(['slug' => ' ']);
    }

    public function test_an_annual_plan_requires_its_duration_in_the_slug(): void
    {
        $term = ProductPlan::factory()->make(['name' => 'Pro', 'period' => 'год']);
        $term->slug = 'pro';

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('слаг тарифа');
        $term->save();
    }

    public function test_offer_cannot_link_a_plan_from_another_service(): void
    {
        $this->seed();
        $link = DB::table('merchant_offer_links')->firstOrFail();
        $otherPlanId = DB::table('product_plans')->where('product_id', '!=', $link->product_id)->value('id');
        $this->assertNotNull($otherPlanId);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('1452 Cannot add or update a child row');
        DB::table('merchant_offer_links')
            ->where('offer_id', $link->offer_id)
            ->where('product_id', $link->product_id)
            ->update(['match_kind' => 'direct', 'plan_id' => $otherPlanId]);
    }

    public function test_offers_without_a_plan_are_linked_only_to_the_service(): void
    {
        $this->seed();

        $links = DB::table('merchant_offer_links')->whereNull('plan_id');
        $this->assertTrue($links->exists());
        $this->assertFalse($links->where('match_kind', '!=', 'service')->exists());
    }

    public function test_historical_prices_can_coexist_but_current_price_must_be_unique(): void
    {
        $this->seed();
        $price = (array) DB::table('plan_prices')->whereNull('closed_at')->firstOrFail();
        unset($price['id'], $price['price_type'], $price['open_key']);

        $historicalId = DB::table('plan_prices')->insertGetId([
            ...$price, 'closed_at' => $price['checked_at'], 'amount_minor' => 0,
        ]);
        $this->assertDatabaseHas('plan_prices', ['id' => $historicalId, 'price_type' => 'free']);
        $this->assertFalse(PriceHistory::currentPlanPrices()->where(['id' => $historicalId])->exists());

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('1062 Duplicate entry');
        DB::table('plan_prices')->insert($price);
    }

    public function test_a_manual_price_takes_priority_until_it_is_closed(): void
    {
        $this->seed();
        $manual = DB::table('plan_prices')->where('channel', 'manual')->firstOrFail();
        $feed = (array) $manual;
        unset($feed['id'], $feed['price_type'], $feed['open_key']);
        $feed['channel'] = 'feed';
        $feed['amount_minor'] += 100;
        $feedId = DB::table('plan_prices')->insertGetId($feed);

        $current = PriceHistory::currentPlanPrices()->where('term_id', $manual->term_id)
            ->where('currency', $manual->currency)->where('market', $manual->market);
        $this->assertSame($manual->id, (clone $current)->soleValue('id'));
        DB::table('plan_prices')->where('id', $manual->id)->update(['closed_at' => $manual->checked_at]);
        $this->assertSame($feedId, $current->soleValue('id'));
    }

    public function test_invalid_json_is_logged_as_a_failure_without_a_snapshot(): void
    {
        $result = app(ParserRunner::class)->check(new BolotoStore, 'admin', '{');
        $this->assertSame('failed', $result['status']);
        $this->assertDatabaseHas('parser_runs', [
            'parser_key' => BolotoStore::KEY, 'status' => 'failed', 'snapshot' => null,
        ]);
    }

    public function test_a_fractional_fee_is_rejected_before_closing_the_current_fee(): void
    {
        $this->seed(CardSeeder::class);
        $fee = DB::table('card_fees')->whereNull('closed_at')->firstOrFail();
        $key = array_intersect_key((array) $fee, array_flip(['card_plan_id', 'operation', 'method', 'condition_code', 'currency']));

        $this->expectException(UnexpectedValueException::class);
        try {
            app(PriceHistory::class)->record('card_fees', $key, ['fixed_minor' => 1.5, 'source_id' => $fee->source_id]);
        } finally {
            $this->assertDatabaseHas('card_fees', ['id' => $fee->id, 'closed_at' => null, 'fixed_minor' => $fee->fixed_minor]);
        }
    }

    public function test_invalid_currency_rolls_back_the_plan_and_preserves_its_current_price(): void
    {
        $plan = ProductPlan::factory()->create(['price_cents' => 900]);
        $plan->price_cents = 1000;
        $plan->regional_prices = ['eur' => 800];

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('Код валюты');
        try {
            $plan->save();
        } finally {
            $this->assertSame(900, $plan->fresh()->price_cents);
            $this->assertDatabaseCount('plan_prices', 1);
            $this->assertDatabaseHas('plan_prices', ['term_id' => $plan->id, 'amount_minor' => 900, 'closed_at' => null]);
        }
    }

    public function test_a_card_minimum_cannot_exceed_its_maximum(): void
    {
        $this->seed(CardSeeder::class);
        $plan = DB::table('card_plans')->firstOrFail();

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('Минимальная сумма');
        app(CardWriter::class)->limit($plan->id, $plan->source_id, now()->toDateString(), 'purchase', 'operation', 'USD', 200, 100);
    }

    public function test_a_zero_merchant_price_does_not_replace_the_current_price(): void
    {
        $this->seed();
        $price = DB::table('merchant_offer_prices')->whereNull('closed_at')->firstOrFail();
        $key = ['offer_id' => $price->offer_id, 'method' => $price->method, 'currency' => $price->currency];

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('Цена предложения');
        try {
            app(PriceHistory::class)->record('merchant_offer_prices', $key, ['amount_minor' => 0, 'source_id' => $price->source_id]);
        } finally {
            $this->assertDatabaseHas('merchant_offer_prices', ['id' => $price->id, 'closed_at' => null, 'amount_minor' => $price->amount_minor]);
        }
    }
}
