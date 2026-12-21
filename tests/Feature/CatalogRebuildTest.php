<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Merchants\MerchantCatalog;
use App\Domains\Pricing\PriceHistory;
use App\Models\Product;
use App\Parsers\Merchants\BolotoStore;
use App\Parsers\ParserRunner;
use App\Parsers\Services\KlingPricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CatalogRebuildTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_database_can_be_seeded_and_refreshed_from_embedded_data_without_network_or_demo_prices(): void
    {
        Http::preventStrayRequests();
        $this->seed();
        $this->artisan('parsers:refresh --manual')->assertSuccessful();
        $this->assertSame(['kling.pricing', 'perplexity.pricing', 'boloto.catalog'], DB::table('parser_runs')
            ->where('status', 'unchanged')->orderBy('id')->pluck('parser_key')->all());
        $this->assertSame(0, DB::table('parser_runs')->whereNotNull('source_url')->count());
        $this->assertDatabaseCount('products', 12);
        $this->assertDatabaseCount('faqs', 4);
        $this->assertDatabaseCount('product_plans', 7);
        $this->assertDatabaseCount('plan_terms', 13);
        $this->assertDatabaseCount('plan_prices', 13);
        $this->assertDatabaseMissing('plan_terms', ['channel' => 'feed']);
        $this->assertPublishedPlanPrice('kling', 'standard', 880);
        $this->assertPublishedPlanPrice('perplexity', 'pro-1y', 20000);
        $this->assertDatabaseCount('merchant_offers', 41);
        $this->assertSame(31, MerchantCatalog::availableOffers()->count());
        $this->assertDatabaseCount('merchant_offer_links', 41);
        $this->assertDatabaseCount('merchant_payment_methods', 3);
        $this->assertDatabaseHas('merchant_payment_methods', ['method' => 'sbp', 'fee_bps' => 600]);
        $this->assertDatabaseHas('merchant_offer_prices', ['method' => 'sbp', 'amount_minor' => 1664200]);
        $this->assertDatabaseCount('card_providers', 4);
        $this->assertDatabaseCount('card_plans', 6);
        $this->assertDatabaseHas('tax_rates', ['country' => 'SG', 'rate_ppm' => 90000]);
        $this->assertDatabaseHas('tax_rates', ['country' => 'US', 'subdivision' => 'OR', 'rate_ppm' => 0]);
        foreach (['product_plans', 'plan_terms'] as $table) {
            $this->assertFalse(Schema::hasColumn($table, 'parser_key'));
            $this->assertFalse(Schema::hasColumn($table, 'variant_key'));
        }
        $this->assertSame(1, DB::scalar('select @@foreign_key_checks'));
        Http::assertNothingSent();
    }

    public function test_manual_parser_only_versions_the_changed_price_and_rejects_partial_updates(): void
    {
        $this->artisan('parsers:refresh --manual')->assertSuccessful();
        $runner = app(ParserRunner::class);
        $parser = new KlingPricing;
        $file = json_decode($parser->localSnapshot(), true, flags: JSON_THROW_ON_ERROR);
        $plan = Product::where('slug', 'kling')->firstOrFail()->plans()->where('slug', 'standard')->firstOrFail();
        $file['plans'][0]['price_cents'] = 920;
        $update = json_encode($file, JSON_THROW_ON_ERROR);
        $this->assertSame('changed', $runner->check($parser, 'schedule', $update)['status']);
        $this->assertSame('unchanged', $runner->check($parser, 'schedule', $update)['status']);
        $this->assertSame(920, $plan->refresh()->price_cents);
        $this->assertDatabaseCount('plan_prices', 14);
        $this->assertSame(13, PriceHistory::currentPlanPrices()->count());
        $this->assertDatabaseHas('plan_prices', ['term_id' => $plan->id, 'amount_minor' => 920, 'closed_at' => null]);
        $this->assertFalse(PriceHistory::currentPlanPrices()->where(['term_id' => $plan->id, 'amount_minor' => 880])->exists());

        $file['plans'][0]['price_cents'] = 999;
        $file['plans'][1]['price_cents'] = 0;
        $this->assertSame('failed', $runner->check($parser, 'schedule', json_encode($file, JSON_THROW_ON_ERROR))['status']);
        array_pop($file['plans']);
        $file['plans'][1]['price_cents'] = 7920;
        $this->assertSame('failed', $runner->check($parser, 'schedule', json_encode($file, JSON_THROW_ON_ERROR))['status']);
        $this->assertSame(920, $plan->refresh()->price_cents);
        $this->assertDatabaseCount('plan_prices', 14);
    }

    public function test_store_reimport_preserves_offer_identity_and_retires_unavailable_prices(): void
    {
        $this->artisan('parsers:refresh --manual')->assertSuccessful();
        $store = app(BolotoStore::class);
        $runner = app(ParserRunner::class);
        $id = MerchantCatalog::availableOffers()->where('slug', 'gemini-pro')->soleValue('id');
        $json = str_replace('1990 ₽ • 1 шт', 'нет в наличии', $store->localSnapshot());
        $this->assertSame('changed', $runner->check($store, 'schedule', $json)['status']);
        $this->assertFalse(MerchantCatalog::availableOffers()->where(['id' => $id])->exists());
        $this->assertDatabaseMissing('merchant_offer_prices', ['offer_id' => $id, 'closed_at' => null]);
        $this->assertSame('failed', $runner->check($store, 'schedule', '{}')['status']);
        $this->assertFalse(MerchantCatalog::availableOffers()->where(['id' => $id])->exists());
        $this->artisan('parsers:refresh --manual')->assertSuccessful();
        $this->assertTrue(MerchantCatalog::availableOffers()->where(['id' => $id, 'slug' => 'gemini-pro'])->exists());
        $this->assertDatabaseCount('merchant_offers', 41);
    }
}
