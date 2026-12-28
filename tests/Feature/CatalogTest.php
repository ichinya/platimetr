<?php

namespace Tests\Feature;

use App\Models\Faq;
use App\Models\Product;
use App\Models\ProductPlan;
use App\Models\Source;
use Database\Seeders\Examples\ExampleCatalogSeeder;
use Database\Seeders\Examples\ExamplePlanSeeder;
use Database\Seeders\Examples\PaymentExampleSeeder;
use Laratesto\Attribute\RefreshDatabase;
use Testo\Assert;
use Testo\Test;
use Tests\TestCase;

#[RefreshDatabase]
class CatalogTest extends TestCase
{
    #[Test]
    public function test_home_shows_the_lowest_published_paid_monthly_price(): void
    {
        $product = Product::factory()->create(['name' => 'Music']);
        foreach ([0, 1599, 1099] as $price) {
            ProductPlan::factory()->for($product)->create(['period' => 'месяц', 'price_cents' => $price]);
        }
        ProductPlan::factory()->for($product)->create(['period' => 'год', 'price_cents' => 999]);
        ProductPlan::factory()->for($product)->create(['period' => 'неделя', 'price_cents' => 399]);
        ProductPlan::factory()->for($product)->create(['period' => 'месяц', 'price_cents' => 499, 'is_published' => false]);

        $this->withoutVite()->page('/')->assertOk()->assertSeeTextInOrder(['Music', 'от $10,99', '/ мес.']);
    }

    #[Test]
    public function test_search_suggestions_cover_the_whole_published_catalog(): void
    {
        Product::factory()->count(5)->create(['sort_order' => 1]);
        Product::factory()->create(['slug' => 'tea', 'name' => 'Tea', 'aliases' => 'чай', 'sort_order' => 2]);
        Product::factory()->create(['name' => 'Hidden', 'is_published' => false]);

        $this->page('/find.json')->assertOk()->assertSee('"/find/tea"', false)
            ->assertSee('Tea')->assertDontSee('Hidden')->assertDontSee('is_published');
    }

    #[Test]
    public function test_the_home_page_loads_before_the_catalog_is_populated(): void
    {
        $this->withoutVite()->page('/')->assertOk()->assertDontSee('/find/suno');
    }

    #[Test]
    public function test_only_published_answers_and_the_first_five_services_appear_in_order(): void
    {
        Product::factory()->create(['name' => 'Hidden', 'sort_order' => 0, 'is_published' => false]);
        foreach ([40, 20, 60, 10, 50, 30] as $order) {
            Product::factory()->create(['name' => 'Product'.$order, 'sort_order' => $order]);
        }
        Faq::factory()->create(['question' => 'Секрет', 'is_published' => false]);
        Faq::factory()->create(['answer' => '<b>Ответ</b>', 'sort_order' => 10]);
        Faq::factory()->create(['answer' => 'До ответа', 'sort_order' => 5]);

        $this->withoutVite()->page('/')->assertOk()
            ->assertSeeTextInOrder(['Product10', 'Product20', 'Product30', 'Product40', 'Product50', 'Все сервисы', 'До ответа'])
            ->assertDontSee('Product60')->assertDontSee('Hidden')->assertDontSee('Секрет')
            ->assertSee('<b>Ответ</b>')->assertDontSee('<b>Ответ</b>', false);
    }

    #[Test]
    public function test_the_picker_only_receives_public_data_and_preserves_an_unknown_price(): void
    {
        $source = Source::factory()->create(['notes' => 'private memo']);
        $product = Product::factory()->create(['name' => 'Tea', 'aliases' => 'чай']);
        ProductPlan::factory()->for($product)->for($source)->create(['name' => 'Annual', 'price_cents' => 1009]);
        ProductPlan::factory()->for($product)->for($source)->create(['name' => 'Monthly', 'price_cents' => null]);
        ProductPlan::factory()->for($product)->create(['name' => 'Secret', 'is_published' => false]);
        Product::factory()->create(['name' => 'Invisible', 'is_published' => false]);

        $response = $this->withoutVite()->page('/find')->assertOk()
            ->assertDontSee('Secret')->assertDontSee('Invisible')->assertDontSee('private memo');
        $products = $response->products();
        Assert::count($products, 1);
        Assert::same($products[0]['aliases'], 'чай');
        Assert::same($products[0]['plans']->pluck('amount')->all(), ['10.09', null]);
        Assert::same($products[0]['plans'][0]['url'], $source->url);
    }

    #[Test]
    public function test_legacy_claude_invoice_is_only_a_source_after_reseeding(): void
    {
        $this->seed(ExamplePlanSeeder::class);
        $claude = Product::query()->where('slug', 'claude')->firstOrFail();
        $source = Source::query()->where('name', 'Снимок счёта Claude Max 5×')->firstOrFail();
        $max = $claude->plans()->where('slug', 'max')->firstOrFail();

        $this->seed(ExamplePlanSeeder::class);

        $this->assertDatabaseMissing('plan_terms', ['source_id' => $source->id]);
        $this->assertModelExists($source);
        Assert::same($claude->plans()->count(), 1);
        Assert::same($max->refresh()->price_cents, 10_000);
    }

    #[Test]
    public function test_reseeding_preserves_edited_tariffs(): void
    {
        $this->seed(ExamplePlanSeeder::class);
        $plan = ProductPlan::query()->where('name', 'Pro')->firstOrFail();
        $plan->update(['price_usd' => '12.30']);
        $this->seed(ExamplePlanSeeder::class);

        Assert::same($plan->fresh()?->price_cents, 1230);
        $this->assertDatabaseCount('product_plans', 2);
        $this->assertDatabaseCount('faqs', 4);
    }

    #[Test]
    public function test_payment_examples_use_distinct_monthly_plans_and_preserve_admin_edits(): void
    {
        $this->seed(ExampleCatalogSeeder::class);
        $chatgpt = Product::query()->where('slug', 'chatgpt')->firstOrFail();
        $suno = Product::query()->where('slug', 'suno')->firstOrFail();
        Assert::same($chatgpt->plans()->where('name', 'Pro 200')->firstOrFail()->price_cents, 20_000);
        Assert::same($suno->plans()->where('name', 'Platinum')->firstOrFail()->price_cents, 12_000);
        $chatgpt->plans()->where('name', 'Plus')->sole()->update(['is_published' => false, 'price_cents' => 1900]);
        $this->seed(PaymentExampleSeeder::class);

        Assert::same($chatgpt->plans()->count(), 5);
        Assert::same($suno->plans()->count(), 3);
        $this->assertDatabaseHas('plan_terms', ['name' => 'Plus', 'is_published' => false]);
        Assert::same($chatgpt->plans()->where('name', 'Plus')->sole()->price_cents, 1900);
        $this->withoutVite()->page('/find')->assertSee('Pro 200')->assertSee('Platinum')->assertDontSee('Plus');
    }
}
