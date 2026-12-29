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
use SimpleXMLElement;
use Testo\Assert;
use Testo\Test;
use Tests\TestCase;

#[RefreshDatabase]
final class SitemapTest extends TestCase
{
    #[Test]
    public function test_sitemap_lists_canonical_public_pages_once_and_follows_publication_changes(): void
    {
        config(['app.url' => 'https://platimetr.ru']);
        Http::preventStrayRequests();
        $this->seed(ExampleCatalogSeeder::class);
        $this->seed(CardSeeder::class);
        $product = Product::factory()->create(['slug' => 'music']);
        ProductPlan::factory()->for($product)->create(['name' => 'Plus']);
        ProductPlan::factory()->for($product)->create(['name' => 'Private', 'is_published' => false]);

        $response = $this->page('/sitemap.xml')->assertOk()->assertHeaderContains('Content-Type', 'application/xml');
        $xml = new SimpleXMLElement((string) $response->getContent());
        $xml->registerXPathNamespace('sm', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $urls = array_map(strval(...), $xml->xpath('/sm:urlset/sm:url/sm:loc') ?: []);

        Assert::same($urls, array_values(array_unique($urls)));
        foreach (['/', '/find', '/tools', '/shops', '/cards', '/cards/kartli', '/find/music', '/find/music/plus',
            '/find/claude/account', '/shops/boloto', '/shops/boloto/chatgpt-pro', '/services', '/providers',
            '/providers/boloto', '/providers/kartli', '/services/music', '/cards/kartli/basic'] as $path) {
            Assert::contains($urls, 'https://platimetr.ru'.$path);
        }
        $canonical = '~^https://platimetr\.ru/(?:(?:find|cards|shops)(?:/[a-z0-9-]+){0,2}|(?:services|providers)(?:/[a-z0-9-]+)?|tools)?$~D';
        Assert::same(preg_grep($canonical, $urls, PREG_GREP_INVERT), []);
        $response->assertDontSee('/find/music/private')->assertDontSee('/find/muse-ai/kyc')->assertDontSee('<lastmod>', false);

        $product->update(['is_published' => false]);
        DB::table('merchants')->where('slug', 'boloto')->update(['is_published' => false]);
        DB::table('card_providers')->where('slug', 'kartli')->update(['is_published' => false]);
        $this->page('/sitemap.xml')->assertOk()
            ->assertDontSee('/find/music')->assertDontSee('/shops/boloto')->assertDontSee('/cards/kartli')
            ->assertDontSee('/services/music')->assertDontSee('/providers/boloto')->assertDontSee('/providers/kartli');
    }
}
