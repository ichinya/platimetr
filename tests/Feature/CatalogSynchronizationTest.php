<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductPlan;
use App\Models\Source;
use App\Parsers\Services\ClaudeSubscriptionPricing;
use Database\Seeders\Examples\ExampleCatalogSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laratesto\Attribute\RefreshDatabase;
use MoonShine\Laravel\Models\MoonshineUser;
use Testo\Assert;
use Testo\Test;
use Tests\TestCase;

#[RefreshDatabase]
class CatalogSynchronizationTest extends TestCase
{
    private const CHECK = '/admin/parsers/claude.subscription-pricing/check';

    private const SYNC = '/admin/parsers/claude.subscription-pricing/sync';

    private const HISTORY = '/admin/page/parsers?history=claude.subscription-pricing';

    /** @return array<string, mixed> */
    private function prices(int $pro = 2000): array
    {
        $plans = [];
        foreach (['pro_monthly' => $pro, 'pro_annual' => 20_000, 'max_5x_monthly' => 10_000, 'max_20x_monthly' => 20_000] as $key => $price) {
            $plans[$key] = [
                'amount_minor' => $price, 'currency' => 'USD', 'interval' => $key === 'pro_annual' ? 'year' : 'month',
            ];
        }

        return ['country' => 'US', 'currency' => 'USD', 'tax_display' => ['show_included' => false], 'plans' => $plans];
    }

    #[Test]
    public function test_live_updates_preserve_edited_labels_and_visibility_without_adding_an_invoice_plan(): void
    {
        $this->seed(ExampleCatalogSeeder::class);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        Http::fakeSequence(ClaudeSubscriptionPricing::SOURCE)
            ->push($this->prices())->push($this->prices(2250))->push($this->prices(2250))->push('{');

        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00:00', 'UTC'));
        $this->post(self::CHECK)->assertRedirect(self::HISTORY);
        $this->page(self::HISTORY)->assertOk()->assertSeeText('Синхронизировано — 4 из 4')
            ->assertSeeText('Опубликовано новых тарифов — 3')->assertSeeText('Привязано существующих — 1')->assertSee(self::SYNC);
        $pro = Product::query()->where('slug', 'claude')->firstOrFail()->plans()->where('slug', 'pro')->firstOrFail();
        Assert::true($pro->is_published);
        $catalog = $this->withoutVite()->page('/find')->assertOk()->products();
        Assert::true($catalog->firstOrFail('slug', 'claude')['plans']->contains('name', 'Ultra'));
        Product::query()->where('slug', 'claude')->firstOrFail()->plans()->where('slug', 'ultra')->firstOrFail()->update(['is_published' => false]);
        Assert::same($pro->price_cents, 2000);
        Assert::same($pro->source->url, 'https://claude.com/pricing');
        $pro->update(['name' => 'Личный Pro', 'note' => 'Сохранить текст']);
        $this->travel(1)->day();
        $this->post(self::CHECK)->assertRedirect();
        $this->assertDatabaseHas('plan_terms', [
            'id' => $pro->id, 'name' => 'Личный Pro',
            'note' => 'Сохранить текст', 'is_published' => true,
        ]);
        $this->page(self::HISTORY)->assertOk()->assertSeeText('Обновлено цен — 1');
        $catalog = $this->page('/find')->assertOk()->assertSee('22.50')->products();
        Assert::false($catalog->firstOrFail('slug', 'claude')['plans']->contains('name', 'Ultra'));
        $this->travel(1)->day();
        $this->post(self::CHECK)->assertRedirect();
        Assert::same($pro->refresh()->verified_on?->toDateString(), '2026-12-12');
        $this->travel(1)->day();
        $this->post(self::CHECK)->assertRedirect();
        Assert::same($pro->refresh()->verified_on?->toDateString(), '2026-12-12');
        Assert::same($pro->price_cents, 2250);
        $this->assertDatabaseMissing('product_plans', ['slug' => 'max-5x']);
        $this->assertDatabaseMissing('product_plans', ['slug' => 'max-5x-1m']);
        Assert::same($pro->product->plans()->where('slug', 'max')->sole()->price_cents, 10_000);
        Assert::same(ProductPlan::query()->where('product_id', $pro->product_id)->where('channel', 'feed')->count(), 4);
        $this->page('/admin/resource/product-plan-resource/product-plan-index-page')->assertOk()
            ->assertSeeText('Личный Pro')->assertSeeText('Вручную')->assertSeeText('Парсер');
    }

    #[Test]
    public function test_editing_cents_preserves_the_feed_and_restores_its_latest_regional_prices(): void
    {
        $plan = ProductPlan::factory()->create(['channel' => 'feed', 'price_cents' => 2000]);
        $plan->regional_prices = ['EUR' => 1800];
        $plan->save();
        $plan->setManualPriceCents(0);
        $plan->regional_prices = ['EUR' => 999];
        $plan->save();
        Assert::same($plan->refresh()->price_type, 'free');
        $this->assertDatabaseHas('plan_prices', [
            'term_id' => $plan->id, 'channel' => 'feed', 'currency' => 'EUR', 'amount_minor' => 1800, 'closed_at' => null,
        ]);
        $plan->price_cents = 2200;
        $plan->regional_prices = ['EUR' => 1950];
        $plan->save();
        Assert::same($plan->refresh()->price_cents, 0);
        Assert::same($plan->months, 0);

        $plan->use_feed_price = true;
        $plan->save();

        Assert::same($plan->refresh()->price_cents, 2200);
        Assert::same($plan->regional_prices, ['EUR' => 1950]);
        Assert::same($plan->months, 1);
    }

    #[Test]
    public function test_editor_override_survives_parser_updates_and_can_be_released_with_the_original_source(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');
        Product::factory()->create(['slug' => 'claude', 'is_published' => true]);
        $source = Source::factory()->create();
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        Http::fakeSequence(ClaudeSubscriptionPricing::SOURCE)->push($this->prices())->push($this->prices(2250));
        $this->post(self::CHECK)->assertRedirect();
        $plan = ProductPlan::query()->where('slug', 'pro')->sole();
        $endpoint = '/admin/resource/product-plan-resource/crud/'.$plan->id;
        $form = [
            'name' => $plan->name, 'product_id' => $plan->product_id, 'period' => $plan->period,
            'price_usd' => '19.99', 'source_id' => $source->id, 'verified_on' => '2026-12-08', 'is_published' => 1,
        ];
        $this->putJson($endpoint, $form)->assertOk();
        $this->putJson($endpoint, $form + ['note' => 'Новое описание'])->assertOk();
        $this->assertDatabaseHas('plan_prices', ['term_id' => $plan->id, 'channel' => 'feed', 'amount_minor' => 2000, 'closed_at' => null]);
        $this->travel(1)->day();
        $this->post(self::CHECK)->assertRedirect();
        $catalog = $this->withoutVite()->page('/find')->assertOk()->products();
        $shown = $catalog->firstOrFail('slug', 'claude')['plans']->firstOrFail('id', $plan->id);
        Assert::same($shown['amount'], '19.99');
        Assert::same($shown['url'], $source->url);
        Assert::same($shown['verified'], '08.12.2026');
        $this->page('/admin/resource/product-plan-resource/product-plan-form-page/'.$plan->id)->assertOk()
            ->assertSeeText('Вернуть цену, источник и дату из парсера');

        $this->putJson($endpoint, $form + ['use_feed_price' => 1])->assertOk();

        $plan->refresh();
        Assert::same($plan->price_usd, '22.50');
        Assert::same($plan->usdPrice()?->source->url, ClaudeSubscriptionPricing::PRICING_PAGE);
        Assert::same($plan->usdPrice()?->verified_on?->toDateString(), '2026-12-11');
        Http::assertSentCount(2);
    }

    #[Test]
    public function test_manual_sync_uses_the_last_verified_snapshot_and_never_treats_an_offline_file_as_a_quote(): void
    {
        $this->seed(ExampleCatalogSeeder::class);
        Http::fakeSequence(ClaudeSubscriptionPricing::SOURCE)->push($this->prices())->push($this->prices());
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        Carbon::setTestNow(Carbon::parse('2026-12-01 10:00:00', 'UTC'));
        $this->post(self::CHECK)->assertRedirect();
        $this->travel(1)->day();
        $this->post(self::CHECK)->assertRedirect();
        Assert::null(DB::table('parser_runs')->latest('id')->value('snapshot'));
        $this->travel(2)->days();
        $file = UploadedFile::fake()->createWithContent('local.json', json_encode($this->prices(500), JSON_THROW_ON_ERROR));
        $this->artisan('parsers:check', ['key' => 'claude.subscription-pricing', 'snapshot' => $file->getRealPath()])->assertSuccessful();
        $plan = Product::query()->where('slug', 'claude')->firstOrFail()->plans()->where('slug', 'pro')->firstOrFail();
        Assert::same($plan->price_cents, 2000);
        $plan->update(['price_cents' => 1550]);
        $this->post(self::SYNC)->assertRedirect(self::HISTORY);
        Assert::same($plan->refresh()->price_cents, 2000);
        Assert::same($plan->verified_on?->toDateString(), '2026-12-02');
        Assert::same(DB::table('parser_runs')->where('parser_key', 'claude.subscription-pricing')->count(), 3);
        Http::assertSentCount(2);
    }

    #[Test]
    public function test_conflicting_manual_plans_are_reported_and_left_intact(): void
    {
        $product = Product::factory()->create(['slug' => 'claude']);
        $manual = ProductPlan::factory()->for($product)->create(['name' => 'Max', 'price_cents' => 12_235]);
        Http::fake([ClaudeSubscriptionPricing::SOURCE => Http::response($this->prices())]);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $this->post(self::CHECK)->assertRedirect();
        $this->page(self::HISTORY)->assertOk()->assertSeeText('Синхронизировано — 3 из 4')->assertSeeText('«Max»');
        Assert::same($manual->refresh()->price_cents, 12_235);
        Assert::same($manual->channel, 'manual');
        $this->assertDatabaseCount('plan_terms', 4);
    }

    #[Test]
    public function test_invalid_snapshot_rolls_back_the_whole_service_without_losing_the_parser_run(): void
    {
        $product = Product::factory()->create(['slug' => 'claude']);
        $record = ['amount_minor' => 2000, 'currency' => 'USD', 'period' => 'P1M'];
        DB::table('parser_runs')->insert([
            'parser_key' => 'claude.subscription-pricing', 'product_slug' => $product->slug, 'origin' => 'admin',
            'status' => 'baseline', 'checked_at' => now(), 'record_count' => 2, 'source_url' => ClaudeSubscriptionPricing::SOURCE,
            'snapshot' => json_encode(['claude.pro.month' => $record, 'claude.max.month' => ['currency' => 'EUR'] + $record], JSON_THROW_ON_ERROR),
        ]);

        $this->artisan('parsers:sync', ['key' => 'claude.subscription-pricing'])->assertFailed();
        $this->assertDatabaseCount('product_plans', 0);
        $this->assertDatabaseCount('sources', 0);
        $this->assertDatabaseCount('parser_runs', 1);
        Assert::true(json_decode((string) DB::table('parser_runs')->value('catalog_sync'), true)['error'] ?? null);
    }

    #[Test]
    public function test_only_an_administrator_can_sync_a_known_idle_parser_with_a_successful_online_check(): void
    {
        Http::fake();
        $this->post(self::SYNC)->assertRedirect(route('moonshine.login'));
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $this->post('/admin/parsers/unknown/sync')->assertNotFound();
        $this->post(self::SYNC)->assertRedirect(self::HISTORY);
        $this->page(self::HISTORY)->assertSeeText('Нет успешной проверки сайта');
        Cache::lock('parser:claude.subscription-pricing', 60)->get(function (): void {
            $this->post(self::SYNC)->assertRedirect(self::HISTORY);
            $this->page(self::HISTORY)->assertSeeText('уже выполняет проверку');
        });
        Http::assertNothingSent();
        $this->assertDatabaseCount('product_plans', 0);
        $this->assertDatabaseCount('parser_runs', 0);
    }
}
