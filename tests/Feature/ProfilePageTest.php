<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductPlan;
use Database\Seeders\CardSeeder;
use Database\Seeders\Examples\ExampleCatalogSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laratesto\Attribute\RefreshDatabase;
use Testo\Test;
use Tests\TestCase;

#[RefreshDatabase]
final class ProfilePageTest extends TestCase
{
    #[Test]
    public function service_overview_uses_published_plans_and_local_artwork(): void
    {
        Http::preventStrayRequests();
        $this->withoutVite();
        $product = Product::factory()->create(['slug' => 'chatgpt', 'name' => 'ChatGPT']);
        ProductPlan::factory()->for($product)->create(['name' => 'Gold', 'price_cents' => 1350]);
        ProductPlan::factory()->for($product)->create(['name' => 'Secret', 'is_published' => false]);

        $this->page('/services')->assertOk()->assertSee('/services/chatgpt');
        $this->page('/services/chatgpt')->assertOk()->assertSee('<h1>ChatGPT</h1>', false)
            ->assertSee('brands/chatgpt.png')->assertSee('brands/chatgpt-art.webp')
            ->assertSee('/find/chatgpt/gold')->assertSee('$13,50')->assertDontSee('Secret');
        $this->page('/find/chatgpt')->assertOk()->assertSee('/services/chatgpt');
        $this->page('/services/chatgpt/')->assertRedirect(route('profiles.service', 'chatgpt'));
        $product->update(['is_published' => false]);
        $this->page('/services/chatgpt')->assertNotFound();
        $this->page('/services')->assertDontSee('/services/chatgpt');
    }

    #[Test]
    public function providers_link_to_their_own_published_cards_and_shops(): void
    {
        Http::preventStrayRequests();
        $this->withoutVite();
        $this->seed(ExampleCatalogSeeder::class);
        $this->seed(CardSeeder::class);

        $this->page('/providers')->assertOk()->assertSee('/providers/kartli')->assertSee('/providers/lachuga');
        $this->page('/providers/lachuga')->assertOk()->assertSee('/shops/lachuga')->assertSee('brands/lachuga-art.webp');
        $this->page('/providers/kartli')->assertOk()->assertSee('/cards/kartli/basic')->assertSee('/cards/kartli/travel')
            ->assertSee('property="og:image" content="'.asset('brands/kartli-preview.png').'"', false);
        $this->page('/cards/kartli/basic')->assertOk()->assertSee('/providers/kartli')->assertSee('Обслуживание')
            ->assertSee('property="og:image" content="'.asset('brands/kartli-preview.png').'"', false)
            ->assertSee('Для подписок')->assertDontSee('Для путешествий');
        $this->page('/cards/zarub/basic')->assertNotFound();
        DB::table('card_plans')->where('slug', 'kartli-basic')->update(['is_published' => false]);
        $this->page('/cards/kartli/basic')->assertNotFound();
        $this->page('/providers/kartli')->assertOk()->assertDontSee('/cards/kartli/basic');
        DB::table('merchants')->where('slug', 'boloto')->update(['is_published' => false]);
        $this->page('/providers/boloto')->assertNotFound();
        $this->page('/providers')->assertDontSee('/providers/boloto')->assertSee('/providers/lachuga');
    }
}
