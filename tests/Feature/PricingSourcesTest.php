<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductPlan;
use App\Parsers\ParserRunner;
use App\Parsers\Services\ClaudeSubscriptionPricing;
use App\Parsers\Services\CodexPricing;
use App\Parsers\Services\CursorPricing;
use App\Parsers\Services\GrokPricing;
use App\Parsers\Services\SunoUsagePlans;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laratesto\Attribute\RefreshDatabase;
use MoonShine\Laravel\Models\MoonshineUser;
use Testo\Assert;
use Testo\Test;

#[RefreshDatabase]
class PricingSourcesTest extends ParserTestCase
{
    #[Test]
    public function test_a_new_source_keeps_its_own_snapshot_even_if_the_prices_match(): void
    {
        Carbon::setTestNow('2027-01-03 08:00:00');
        $parser = new GrokPricing;
        $runner = app(ParserRunner::class);
        Product::factory()->create(['slug' => 'grok']);
        $page = $this->fixture('pricing-grok.html');
        Http::fakeSequence(GrokPricing::SOURCE)->push($page)->push($page)->pushStatus(503);
        $runner->check($parser, 'schedule');
        DB::table('parser_runs')->where('parser_key', $parser->key())->update(['source_url' => 'https://example.org/old']);

        Assert::true($runner->sync($parser)['error']);
        Assert::same($runner->check($parser, 'schedule')['status'], 'baseline');
        $this->travel(1)->day();
        $backup = $runner->check($parser, 'schedule');

        Assert::same($backup['status'], 'unchanged');
        Assert::same($backup['snapshot_on'] ?? null, '2027-01-03');
        Assert::false($backup['sync']['error'] ?? true);
        Http::assertSentCount(3);
    }

    #[Test]
    public function test_missing_or_damaged_online_payload_uses_the_bundled_verification_date(): void
    {
        Carbon::setTestNow('2027-01-03 08:00:00');
        $parser = new GrokPricing;
        $runner = app(ParserRunner::class);
        Product::factory()->create(['slug' => 'grok']);
        Http::fake([GrokPricing::SOURCE => Http::response('', 503)]);
        foreach ([null, '{', '{}'] as $snapshot) {
            DB::table('parser_runs')->insert([
                'parser_key' => $parser->key(), 'product_slug' => 'grok', 'source_url' => GrokPricing::SOURCE,
                'origin' => 'schedule', 'status' => 'unchanged', 'checked_at' => now(), 'record_count' => 9, 'snapshot' => $snapshot,
            ]);

            $result = $runner->check($parser, 'schedule');

            Assert::same($result['snapshot_on'] ?? null, '2026-12-26');
            Assert::false($result['sync']['error'] ?? true);
            Assert::same(ProductPlan::query()->where('slug', 'plus')->sole()->verified_on?->toDateString(), '2026-12-26');
        }
        Http::assertSentCount(3);
    }

    #[Test]
    public function test_unavailable_sites_publish_dated_bundled_plans_even_on_repeated_sync(): void
    {
        Carbon::setTestNow('2027-01-03 08:00:00');
        Http::fake([
            CodexPricing::SOURCE => Http::response('', 403),
            CursorPricing::SOURCE => Http::failedConnection(),
            GrokPricing::SOURCE => Http::response('', 503),
        ]);
        foreach ([new CodexPricing, new CursorPricing, new GrokPricing] as $parser) {
            $product = Product::factory()->create(['slug' => $parser->productSlug()]);
            $runner = app(ParserRunner::class);
            $result = $runner->check($parser, 'schedule');
            Assert::same($result['status'], 'baseline');
            Assert::notBlank($result['fallback_reason']);
            Assert::same($result['snapshot_on'] ?? null, '2026-12-26');
            Assert::false($result['sync']['error'] ?? null);
            Assert::same($runner->check($parser, 'schedule')['status'], 'unchanged');
            Assert::false($runner->sync($parser)['error']);
            $plans = ProductPlan::query()->where('product_id', $product->id)->get();
            Assert::same($plans->count(), $parser instanceof CodexPricing ? 6 : 9);
            foreach ($plans as $plan) {
                Assert::same($plan->verified_on?->toDateString(), '2026-12-26');
            }
        }
    }

    #[Test]
    public function test_codex_checks_both_sources_and_keeps_regional_prices_separate_from_usd(): void
    {
        Carbon::setTestNow('2027-01-02 20:00:00');
        Http::fakeSequence(CodexPricing::SOURCE)
            ->push(self::CODEX_PAGE, 200, ['Content-Type' => 'text/html; charset=utf-8'])
            ->push(self::CODEX_PAGE)
            ->push(self::CODEX_PAGE)
            ->push(self::CODEX_PAGE);
        Http::fakeSequence(CodexPricing::REFERENCE)
            ->push(self::CODEX_USD)
            ->pushStatus(503)
            ->push(self::CODEX_USD)
            ->push(str_replace('price="$20"', 'price="$21"', self::CODEX_USD));
        $product = Product::factory()->create(['name' => 'ChatGPT / Codex', 'slug' => 'chatgpt']);
        $plan = ProductPlan::factory()->for($product)->create(['name' => 'Plus', 'price_cents' => 1900]);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $history = self::PAGE.'?history=codex.pricing';
        $this->page(self::PAGE)->assertOk()->assertSeeText('Тарифы Codex')->assertSeeText('ChatGPT / Codex')
            ->assertSee(CodexPricing::SOURCE)->assertSee(CodexPricing::REFERENCE);
        $this->post('/admin/parsers/codex.pricing/check')->assertRedirect($history);
        Http::assertSent(static fn (Request $request): bool => $request->url() === 'https://chatgpt.com/ru-RU/codex/pricing/'
            && $request->hasHeader('Accept', 'text/html'));
        Http::assertSent(static fn (Request $request): bool => $request->url() === CodexPricing::REFERENCE
            && $request->hasHeader('Accept', 'text/markdown'));
        $this->assertDatabaseHas('parser_runs', [
            'origin' => 'admin', 'parser_key' => 'codex.pricing', 'product_slug' => 'chatgpt',
            'source_url' => CodexPricing::SOURCE, 'reference_url' => CodexPricing::REFERENCE, 'record_count' => 6,
        ]);
        /** @var array<string,array{amount_minor:int,currency:string,page_price:?array<string,mixed>}> $prices */
        $prices = json_decode((string) DB::table('parser_runs')->value('snapshot'), true, flags: JSON_THROW_ON_ERROR);
        Assert::same($prices['chatgpt.plus.month']['amount_minor'], 2000);
        Assert::same($prices['chatgpt.plus.month']['currency'], 'USD');
        Assert::same($prices['chatgpt.plus.month']['page_price']['currency'] ?? null, 'EUR');
        Assert::same($prices['chatgpt.plus.month']['page_price']['amount_minor'] ?? null, 2300);
        Assert::true($prices['chatgpt.pro_100.month']['page_price']['is_minimum'] ?? null);
        Assert::null($prices['chatgpt.pro_200.month']['page_price']);
        Assert::same($prices['chatgpt.pro_500.month']['amount_minor'], 50_000);
        Carbon::setTestNow('2027-01-06 07:00:00');
        $this->post('/admin/parsers/codex.pricing/check')->assertRedirect($history);
        $this->page($history)->assertOk()->assertSeeText('HTTP 503');
        $this->assertDatabaseHas('parser_runs', ['parser_key' => 'codex.pricing', 'snapshot_on' => '2027-01-03']);
        $this->post('/admin/parsers/codex.pricing/check')->assertRedirect($history);
        $this->post('/admin/parsers/codex.pricing/check')->assertRedirect($history);
        Assert::same(DB::table('parser_runs')->orderBy('id')->pluck('status')->all(), ['baseline', 'unchanged', 'unchanged', 'changed']);
        Assert::same(DB::table('parser_runs')->whereNotNull('snapshot')->count(), 2);
        $this->page($history)->assertOk()->assertSeeText('chatgpt.plus.month')->assertSeeText('learn.chatgpt.com');
        Assert::same($plan->fresh()?->price_cents, 1900);
        Http::assertSentCount(8);
    }

    #[Test]
    public function test_a_change_only_to_a_local_price_is_published_without_changing_usd_or_creating_a_plan(): void
    {
        Product::factory()->create(['slug' => 'suno']);
        /** @var array{plans:list<array{prices:list<array<string,mixed>>}>} $snapshot */
        $snapshot = json_decode($this->snapshot(), true, flags: JSON_THROW_ON_ERROR);
        $snapshot['plans'][1]['prices'][2]['price'] = 9.25;
        Http::fakeSequence(SunoUsagePlans::SOURCE)->push($this->snapshot())->push($snapshot);
        $runner = app(ParserRunner::class);
        $parser = app(SunoUsagePlans::class);
        $runner->check($parser, 'schedule');
        $plan = ProductPlan::query()->where('slug', 'pro')->firstOrFail();
        Assert::same($plan->regional_prices, ['EUR' => 900]);

        $result = $runner->check($parser, 'schedule');
        Assert::same($result['status'], 'changed');
        Assert::false($result['sync']['error'] ?? null);
        Assert::same($plan->refresh()->regional_prices, ['EUR' => 925]);
        Assert::same($plan->price_cents, 1000);
        $this->assertDatabaseCount('plan_terms', 7);
    }

    #[Test]
    public function test_the_admin_can_edit_a_synchronized_free_plan_without_changing_its_zero_price(): void
    {
        Product::factory()->create(['slug' => 'suno']);
        Http::fake([SunoUsagePlans::SOURCE => Http::response($this->snapshot())]);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $this->post(self::CHECK)->assertRedirect();
        $free = ProductPlan::query()->where('slug', 'free')->firstOrFail();
        $this->putJson('/admin/resource/product-plan-resource/crud/'.$free->id, [
            'name' => 'Бесплатный', 'price_usd' => '0.00', 'product_id' => $free->product_id,
            'source_id' => $free->source_id, 'period' => $free->period, 'is_published' => 0,
        ])->assertOk();
        $this->artisan('parsers:sync', ['key' => 'suno.usage-plans'])->assertSuccessful();
        $this->assertDatabaseCount('plan_terms', 7);
        Assert::same($free->refresh()->name, 'Бесплатный');
        Assert::same($free->price_cents, 0);
        Assert::false($free->is_published);
    }

    #[Test]
    public function test_local_codex_checks_require_both_files_and_never_request_the_site(): void
    {
        Http::fake();
        $page = UploadedFile::fake()->createWithContent('pricing.html', self::CODEX_PAGE);
        $reference = UploadedFile::fake()->createWithContent('pricing.md', self::CODEX_USD);
        $args = ['key' => 'codex.pricing', 'snapshot' => $page->getRealPath()];
        $this->artisan('parsers:check', $args)->assertFailed();
        $this->assertDatabaseCount('parser_runs', 0);
        $this->artisan('parsers:check', $args + ['reference' => $reference->getRealPath()])->assertSuccessful();
        $this->assertDatabaseHas('parser_runs', ['parser_key' => 'codex.pricing', 'record_count' => 6, 'source_url' => null, 'reference_url' => null]);
        Http::assertNothingSent();
    }

    #[Test]
    public function test_claude_prefers_us_json_and_tracks_the_fallback_without_reporting_a_price_change(): void
    {
        Http::fakeSequence(ClaudeSubscriptionPricing::SOURCE)
            ->push(self::CLAUDE_US)
            ->pushStatus(403)
            ->push(str_replace('"amount_minor":2000,', '"amount_minor":2150,', self::CLAUDE_US));
        Http::fakeSequence(ClaudeSubscriptionPricing::PRICING_PAGE)->push(<<<'HTML'
            <p data-plan="pro_annual" data-plan-field="amount_per_month">$17</p>
            <span data-plan="pro_annual" data-plan-field="amount_total">$200</span>
            <span data-plan="pro_monthly">$20</span>
            <p data-plan="max_5x_monthly">$100</p>
            <p data-plan="max_20x_monthly">$200</p>
            HTML, 200, ['Content-Type' => 'text/html']);
        Product::factory()->create(['name' => 'Сервис Claude', 'slug' => 'claude']);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $history = self::PAGE.'?history=claude.subscription-pricing';
        $this->page(self::PAGE)->assertOk()->assertSeeText('Тарифы Claude')
            ->assertSeeText('Сервис Claude')->assertSee(ClaudeSubscriptionPricing::SOURCE);
        $this->post(self::CLAUDE_CHECK)->assertRedirect($history);
        Http::assertSentCount(1);
        Http::assertSent(static fn (Request $request): bool => $request->url() === 'https://claude.ai/api/billing/subscription_pricing?country=US'
            && $request->method() === 'GET' && $request->hasHeader('Accept', 'application/json'));
        $this->assertDatabaseHas('parser_runs', [
            'parser_key' => 'claude.subscription-pricing', 'status' => 'baseline', 'source_url' => ClaudeSubscriptionPricing::SOURCE,
            'fallback_reason' => null, 'record_count' => 4,
        ]);
        $this->post(self::CLAUDE_CHECK)->assertRedirect($history);
        Http::assertSentCount(3);
        Http::assertSent(static fn (Request $request): bool => $request->url() === ClaudeSubscriptionPricing::PRICING_PAGE
            && $request->hasHeader('Accept', 'text/html'));
        $this->assertDatabaseHas('parser_runs', [
            'status' => 'unchanged', 'source_url' => ClaudeSubscriptionPricing::PRICING_PAGE, 'snapshot' => null,
        ]);
        $this->page($history)->assertOk()->assertSeeText('HTTP 403')
            ->assertSee(ClaudeSubscriptionPricing::PRICING_PAGE)->assertSeeText('Без изменений');
        $this->post(self::CLAUDE_CHECK)->assertRedirect($history);
        $this->page(self::PAGE)->assertOk()->assertDontSeeText('HTTP 403');
        $this->page($history)->assertOk()->assertSeeText('claude.pro.month')->assertSeeText('Данные изменились');
        Http::assertSentCount(4);
    }

    #[Test]
    public function test_claude_regional_data_or_an_unusable_fallback_cannot_overwrite_the_us_snapshot(): void
    {
        Http::fakeSequence(ClaudeSubscriptionPricing::SOURCE)
            ->push(self::CLAUDE_US)
            ->push(['country' => 'DE', 'currency' => 'EUR', 'tax_display' => ['show_included' => true]])
            ->pushStatus(403)
            ->push(self::CLAUDE_US);
        Http::fakeSequence(ClaudeSubscriptionPricing::PRICING_PAGE)->push('<html>Unavailable</html>');
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        for ($i = 0; $i < 4; $i++) {
            $this->post(self::CLAUDE_CHECK)->assertRedirect();
        }
        Assert::same(DB::table('parser_runs')->orderBy('id')->pluck('status')->all(), ['baseline', 'failed', 'failed', 'unchanged']);
        Assert::same(DB::table('parser_runs')->where('status', 'failed')->latest('id')->value('error'), 'Нет корректной цены Claude для pro_monthly.');
        Assert::same(DB::table('parser_runs')->whereNotNull('snapshot')->count(), 1);
        Http::assertSentCount(5);
    }

    #[Test]
    public function test_rechecking_a_local_snapshot_offline_records_no_changes(): void
    {
        Http::fake();
        $file = UploadedFile::fake()->createWithContent('plans.json', $this->snapshot());
        $args = ['key' => 'suno.usage-plans', 'snapshot' => $file->getRealPath()];
        $this->artisan('parsers:check', $args)->assertSuccessful();
        $this->artisan('parsers:check', $args)->assertSuccessful();
        Http::assertNothingSent();
        Assert::same(DB::table('parser_runs')->where('origin', 'cli')->orderBy('id')->pluck('status')->all(), ['baseline', 'unchanged']);
    }
}
