<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Merchants\MerchantCatalog;
use App\Domains\Pricing\PriceHistory;
use App\Models\Product;
use App\Parsers\Merchants\BolotoStore;
use App\Parsers\ParserRunner;
use App\Parsers\Services\KlingPricing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Laratesto\Attribute\RefreshDatabase;
use Testo\Assert;
use Testo\Test;
use Tests\TestCase;

#[RefreshDatabase]
class CatalogRebuildTest extends TestCase
{
    #[Test]
    public function test_empty_database_can_be_seeded_and_refreshed_from_embedded_data_without_network_or_demo_prices(): void
    {
        Http::preventStrayRequests();
        $this->seed();
        $this->artisan('parsers:refresh', ['--manual' => true])->assertSuccessful();
        Assert::same(DB::table('parser_runs')
            ->where('status', 'unchanged')->orderBy('id')->pluck('parser_key')->all(), ['kling.pricing', 'perplexity.pricing', 'boloto.catalog']);
        Assert::same(DB::table('parser_runs')->whereNotNull('source_url')->count(), 0);
        $this->assertDatabaseCount('products', 12);
        $this->assertDatabaseCount('faqs', 4);
        $this->assertDatabaseCount('product_plans', 7);
        $this->assertDatabaseCount('plan_terms', 13);
        $this->assertDatabaseCount('plan_prices', 13);
        $this->assertDatabaseMissing('plan_terms', ['channel' => 'feed']);
        $this->assertPublishedPlanPrice('kling', 'standard', 880);
        $this->assertPublishedPlanPrice('perplexity', 'pro-1y', 20_000);
        $this->assertDatabaseCount('merchant_offers', 41);
        Assert::same(MerchantCatalog::availableOffers()->count(), 30);
        $this->assertDatabaseCount('merchant_offer_links', 41);
        $this->assertDatabaseCount('merchant_payment_methods', 3);
        $this->assertDatabaseHas('merchant_payment_methods', ['method' => 'sbp', 'fee_bps' => 600]);
        $this->assertDatabaseHas('merchant_offer_prices', ['method' => 'sbp', 'amount_minor' => 1_664_200]);
        $this->assertDatabaseCount('card_providers', 4);
        $this->assertDatabaseCount('card_plans', 5);
        $this->assertDatabaseHas('card_providers', ['slug' => 'zarub']);
        $this->assertDatabaseMissing('card_plans', ['slug' => 'zarub']);
        $this->assertDatabaseHas('tax_rates', ['country' => 'SG', 'rate_ppm' => 90_000]);
        $this->assertDatabaseHas('tax_rates', ['country' => 'US', 'subdivision' => 'OR', 'rate_ppm' => 0]);
        foreach (['product_plans', 'plan_terms'] as $table) {
            Assert::false(Schema::hasColumn($table, 'parser_key'));
            Assert::false(Schema::hasColumn($table, 'variant_key'));
        }
        Assert::same(DB::scalar('select @@foreign_key_checks'), 1);
        Http::assertNothingSent();
    }

    #[Test]
    public function test_manual_parser_only_versions_the_changed_price_and_rejects_partial_updates(): void
    {
        $this->artisan('parsers:refresh', ['--manual' => true])->assertSuccessful();
        $runner = app(ParserRunner::class);
        $parser = new KlingPricing;
        /** @var array{plans:list<array<string,mixed>>} $file */
        $file = json_decode($parser->localSnapshot(), true, flags: JSON_THROW_ON_ERROR);
        $plan = Product::query()->where('slug', 'kling')->firstOrFail()->plans()->where('slug', 'standard')->firstOrFail();
        $file['plans'][0]['price_cents'] = 920;
        $update = json_encode($file, JSON_THROW_ON_ERROR);
        Assert::same($runner->check($parser, 'schedule', $update)['status'], 'changed');
        Assert::same($runner->check($parser, 'schedule', $update)['status'], 'unchanged');
        Assert::same($plan->refresh()->price_cents, 920);
        $this->assertDatabaseCount('plan_prices', 14);
        Assert::same(PriceHistory::currentPlanPrices()->count(), 13);
        $this->assertDatabaseHas('plan_prices', ['term_id' => $plan->id, 'amount_minor' => 920, 'closed_at' => null]);
        Assert::false(PriceHistory::currentPlanPrices()->where(['term_id' => $plan->id, 'amount_minor' => 880])->exists());

        $file['plans'][0]['price_cents'] = 999;
        $file['plans'][1]['price_cents'] = 0;
        Assert::same($runner->check($parser, 'schedule', json_encode($file, JSON_THROW_ON_ERROR))['status'], 'failed');
        array_pop($file['plans']);
        $file['plans'][1]['price_cents'] = 7920;
        Assert::same($runner->check($parser, 'schedule', json_encode($file, JSON_THROW_ON_ERROR))['status'], 'failed');
        Assert::same($plan->refresh()->price_cents, 920);
        $this->assertDatabaseCount('plan_prices', 14);
    }

    #[Test]
    public function test_store_reimport_preserves_offer_identity_and_retires_unavailable_prices(): void
    {
        $this->artisan('parsers:refresh', ['--manual' => true])->assertSuccessful();
        $store = app(BolotoStore::class);
        $runner = app(ParserRunner::class);
        $json = str_replace('1990 ₽ • нет в наличии', '1990 ₽ • 1 шт', $store->localSnapshot());
        Assert::same($runner->check($store, 'schedule', $json)['status'], 'changed');
        $id = MerchantCatalog::availableOffers()->where('slug', 'gemini-pro')->soleValue('id');
        $this->artisan('parsers:refresh', ['--manual' => true])->assertSuccessful();
        Assert::false(MerchantCatalog::availableOffers()->where(['id' => $id])->exists());
        $this->assertDatabaseMissing('merchant_offer_prices', ['offer_id' => $id, 'closed_at' => null]);
        Assert::same($runner->check($store, 'schedule', '{}')['status'], 'failed');
        Assert::false(MerchantCatalog::availableOffers()->where(['id' => $id])->exists());
        Assert::same($runner->check($store, 'schedule', $json)['status'], 'changed');
        Assert::true(MerchantCatalog::availableOffers()->where(['id' => $id, 'slug' => 'gemini-pro'])->exists());
        $this->assertDatabaseCount('merchant_offers', 41);
    }
}
