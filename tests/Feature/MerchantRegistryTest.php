<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Merchants\MerchantRegistry;
use App\Domains\Merchants\Providers\Boloto;
use App\Domains\Merchants\Providers\Lachuga;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Fixtures\Merchants\Providers\SampleStore;
use Tests\TestCase;

final class MerchantRegistryTest extends TestCase
{
    use RefreshDatabase;

    public function test_providers_are_discovered_by_slug_and_unknown_shops_are_rejected(): void
    {
        $registry = app(MerchantRegistry::class);
        $this->assertInstanceOf(Boloto::class, $registry->find('boloto'));
        $this->assertInstanceOf(Lachuga::class, $registry->find('lachuga'));
        $this->assertNull($registry->find('unregistered'));
        $this->get('/shops/unregistered')->assertNotFound();
        $this->get('/shops/unregistered/kling-standard')->assertNotFound();
    }

    public function test_a_new_provider_publishes_prices_and_uses_the_default_offer_page(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();

        $registry = new MerchantRegistry(__DIR__.'/../Fixtures/Merchants/Providers', 'Tests\\Fixtures\\Merchants\\Providers');
        $this->app->instance(MerchantRegistry::class, $registry);
        $this->assertInstanceOf(SampleStore::class, $registry->find('sample-store'));

        $this->seed();
        $this->assertDatabaseHas('merchants', ['slug' => 'sample-store']);
        $this->artisan('parsers:refresh --manual')->assertSuccessful();

        $offer = DB::table('merchant_offers')->where('slug', 'kling-standard')->sole();
        $this->assertDatabaseHas('merchant_offer_links', ['offer_id' => $offer->id, 'match_kind' => 'direct']);
        $price = DB::table('merchant_offer_prices')->where('offer_id', $offer->id)->sole();
        $this->assertSame('sbp', $price->method);
        $this->assertSame(123000, $price->amount_minor);

        $this->get('/shops/sample-store')->assertOk()->assertSee('/shops/sample-store/kling-standard');
        $this->get('/shops/sample-store/kling-standard')->assertOk()->assertViewIs('intermediaries.offer')
            ->assertSeeText('1 230 ₽')->assertSee('/find/kling/standard')->assertSee('https://store.example/shop');
        $this->get('/shops/sample-store/unknown')->assertNotFound();
        $this->get('/tools')->assertOk()->assertSee('/shops/sample-store');
        $page = $this->get('/find/kling/standard')->assertOk();
        $this->assertSame('kling-standard', $page->viewData('merchants')['sample-store']['items'][0]['slug']);
        Http::assertNothingSent();
    }
}
