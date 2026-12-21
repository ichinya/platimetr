<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Merchants\MerchantRegistry;
use App\Domains\Merchants\Providers\Boloto;
use App\Domains\Merchants\Providers\Lachuga;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laratesto\Attribute\RefreshDatabase;
use Testo\Assert;
use Testo\Test;
use Tests\Fixtures\Merchants\Providers\SampleStore;
use Tests\TestCase;

#[RefreshDatabase]
final class MerchantRegistryTest extends TestCase
{
    #[Test]
    public function test_providers_are_discovered_by_slug_and_unknown_shops_are_rejected(): void
    {
        $registry = app(MerchantRegistry::class);
        Assert::instanceOf($registry->find('boloto'), Boloto::class);
        Assert::instanceOf($registry->find('lachuga'), Lachuga::class);
        Assert::null($registry->find('unregistered'));
        $this->page('/shops/unregistered')->assertNotFound();
        $this->page('/shops/unregistered/kling-standard')->assertNotFound();
    }

    #[Test]
    public function test_a_new_provider_publishes_prices_and_uses_the_default_offer_page(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();

        $registry = new MerchantRegistry(__DIR__.'/../Fixtures/Merchants/Providers', 'Tests\\Fixtures\\Merchants\\Providers');
        $this->app()->instance(MerchantRegistry::class, $registry);
        Assert::instanceOf($registry->find('sample-store'), SampleStore::class);

        $this->seed();
        $this->assertDatabaseHas('merchants', ['slug' => 'sample-store']);
        $this->artisan('parsers:refresh', ['--manual' => true])->assertSuccessful();

        $offer = DB::table('merchant_offers')->where('slug', 'kling-standard')->sole();
        $this->assertDatabaseHas('merchant_offer_links', ['offer_id' => $offer->id, 'match_kind' => 'direct']);
        $price = DB::table('merchant_offer_prices')->where('offer_id', $offer->id)->sole();
        Assert::same($price->method, 'sbp');
        Assert::same($price->amount_minor, 123000);

        $this->page('/shops/sample-store')->assertOk()->assertSee('/shops/sample-store/kling-standard');
        $this->page('/shops/sample-store/kling-standard')->assertOk()->assertViewIs('intermediaries.offer')
            ->assertSeeText('1 230 ₽')->assertSee('/find/kling/standard')->assertSee('https://store.example/shop');
        $this->page('/shops/sample-store/unknown')->assertNotFound();
        $this->page('/tools')->assertOk()->assertSee('/shops/sample-store');
        $page = $this->page('/find/kling/standard')->assertOk();
        Assert::same($page->viewData('merchants')['sample-store']['items'][0]['slug'], 'kling-standard');
        Http::assertNothingSent();
    }
}
