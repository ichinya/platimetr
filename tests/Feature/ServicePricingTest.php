<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductPlan;
use App\Parsers\Merchants\BolotoStore;
use App\Parsers\ParserRegistry;
use App\Parsers\ParserRunner;
use App\Parsers\Services\GeminiPricing;
use App\Parsers\Services\KimiPricing;
use App\Parsers\Services\KlingPricing;
use App\Parsers\Support\ManualPricing;
use App\Parsers\Support\ServicePricing;
use Database\Seeders\Examples\ExampleCatalogSeeder;
use Database\Seeders\ManualServicePricesSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laratesto\Attribute\RefreshDatabase;
use MoonShine\Laravel\Models\MoonshineUser;
use Testo\Assert;
use Testo\Data\DataProvider;
use Testo\Test;
use Tests\TestCase;
use UnexpectedValueException;

#[RefreshDatabase]
class ServicePricingTest extends TestCase
{
    protected function setUpLaravel(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
    }

    /** @return array<string, array{int, string, int, string, string}> */
    public static function prices(): array
    {
        return [
            'gemini' => [6, 'gemini.ultra-20x.month', 19_999, 'Ultra 20x', 'ultra-20x'],
            'runway' => [7, 'runway.standard.year', 14_400, 'Standard (год)', 'standard-1y'],
            'opencode' => [2, 'opencode.go-plus.month', 4000, 'Go Plus', 'go-plus'],
            'grok' => [9, 'grok.super.year', 100_000, 'Super (год)', 'super-1y'],
            'cursor' => [9, 'cursor.ultra.year', 200_000, 'Ultra (год)', 'ultra-1y'],
            'kimi' => [9, 'kimi.pro.year', 37_200, 'Pro (год)', 'pro-1y'],
            'muse-ai' => [2, 'muse-ai.power.month', 2000, 'Power', 'power'],
        ];
    }

    #[Test]
    #[DataProvider('prices')]
    public function test_parser_publishes_only_complete_personal_prices(int $count, string $key, int $cents, string $title, string $path): void
    {
        $service = explode('.', $key)[0];
        $this->seed(ExampleCatalogSeeder::class);
        $parser = app(ParserRegistry::class)->find($service.'.pricing');
        Assert::instanceOf($parser, ServicePricing::class);
        Assert::same($parser->productSlug(), $service);
        $fixture = $this->fixture('pricing-'.$service.($service === 'kimi' ? '.json' : '.html'));
        Http::fakeSequence($parser->sourceUrl())->push($fixture)->push($fixture)->push('<html>Unavailable</html>');
        if ($service === 'gemini') {
            $reference = $this->fixture('pricing-google-one.html');
            Http::fakeSequence(GeminiPricing::REFERENCE)->push($reference)->push($reference);
        }
        $runner = app(ParserRunner::class);
        $result = $runner->check($parser, 'schedule');
        Assert::same($result['status'], 'baseline');
        Assert::false($result['sync']['error'] ?? null);
        Assert::count($result['records'], $count);
        Assert::same($result['records'][$key]['amount_minor'], $cents);
        Assert::same($result['records'][$key]['currency'], 'USD');
        Assert::same($parser->catalogPlanName($key), $title);
        Assert::same($runner->check($parser, 'schedule')['status'], 'unchanged');
        Assert::same($runner->check($parser, 'schedule')['status'], 'failed');
        Assert::same(Product::query()->where('slug', $service)->firstOrFail()->plans()->where('channel', 'feed')->count(), $count);
        $this->assertDatabaseHas('plan_terms', [
            'product_id' => Product::query()->where('slug', $service)->value('id'), 'slug' => $path, 'is_published' => true,
        ]);
        Assert::same(Product::query()->where('slug', $service)->sole()->plans()->where('slug', $path)->sole()->price_cents, $cents);
        $this->page('/find/'.$service)->assertOk()->assertViewIs('plans')
            ->assertViewHas('services')->assertSee('/find/'.$service.'/'.$path);
        $this->page('/find/'.$service.'/'.$path)->assertOk()->assertViewHas('service', $service);
        $this->page('/find/'.$service.'?invoice=1')->assertOk()->assertViewIs('find')->assertViewHas('selectedPlan', null);
        Http::assertSentCount($service === 'gemini' ? 5 : 3);
        if ($service === 'kimi') {
            Http::assertSent(static fn (Request $request): bool => $request->method() === 'POST'
                && $request->url() === KimiPricing::SOURCE
                && $request->hasHeader('Connect-Protocol-Version', '1')
                && ! $request->hasHeader('Authorization')
                && $request->data() === ['payment_channel' => 'PAYMENT_CHANNEL_UNSPECIFIED']);
        }
    }

    #[Test]
    public function test_kimi_shows_legacy_names_beside_current_prices_without_creating_extra_plans(): void
    {
        $this->seed(ExampleCatalogSeeder::class);
        Http::fakeSequence(KimiPricing::SOURCE)->push($this->fixture('pricing-kimi.json'));
        Assert::false(app(ParserRunner::class)->check(new KimiPricing, 'schedule')['sync']['error'] ?? null);

        $this->page('/find/kimi')->assertOk()->assertSeeTextInOrder([
            'Plus', 'Kimi MODERATO', 'На месяц', '$19', 'Скидка 21,1% · $48', 'На год', '$180',
            'Pro', 'Kimi ALLEGRETTO', '$39', 'Скидка 20,5% · $96', '$372',
            'Max', 'Kimi ALLEGRO', '$99', 'Скидка 20,2% · $240', '$948',
            'Ultra', 'Kimi VIVACE', '$199', 'Скидка 20,1% · $480', '$1 908',
        ])->assertSeeText('недельный лимит Kimi Code');
        $catalog = $this->page('/find/kimi/plus')->assertOk()->products()->keyBy('slug');
        $plans = $catalog['kimi']['plans']->keyBy('path');
        Assert::count($plans, 9);
        Assert::same($plans['/find/kimi/plus']['legacyName'], 'MODERATO');
        Assert::same($plans['/find/kimi/pro-1y']['legacyName'], 'ALLEGRETTO');
        Assert::null($plans['/find/kimi/free']['legacyName']);
        Assert::blank($catalog['chatgpt']['plans']->pluck('legacyName')->filter());
        Http::assertSentCount(1);
    }

    #[Test]
    public function test_gemini_picker_without_extra_services_opens_from_the_homepage_through_the_https_proxy(): void
    {
        $this->seed(ExampleCatalogSeeder::class);
        $gemini = Product::query()->where('slug', 'gemini')->firstOrFail();
        foreach (['месяц' => 'Pro', 'год' => 'Pro (год)'] as $period => $name) {
            ProductPlan::factory()->for($gemini)->create([
                'name' => $name, 'period' => $period, 'is_published' => true,
            ]);
        }

        $origin = 'https://preview.example.test';
        config(['app.url' => $origin]);
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->withHeader('X-Forwarded-Proto', 'https');
        $local = 'http://127.0.0.1:18643';
        $this->page($local.'/')->assertOk()->assertSee($origin.'/find/gemini');
        $this->from($origin.'/')->page($local.'/find/gemini')->assertOk()->assertViewIs('plans')
            ->assertViewHas('services', collect())
            ->assertSeeText('Тарифы Gemini')->assertDontSeeText('Услуги посредников')
            ->assertSee($origin.'/find/gemini/pro')->assertSee($origin.'/find/gemini/pro-1y');
        Http::assertNothingSent();
    }

    #[Test]
    public function test_admin_refresh_updates_the_matching_price_and_rejects_an_incomplete_us_catalog(): void
    {
        $this->seed(ExampleCatalogSeeder::class);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $this->page('/admin/page/parsers')->assertOk()->assertSeeText('Тарифы Gemini')
            ->assertSeeText('Тарифы OpenCode')->assertSeeText('Тарифы Muse AI');
        $html = $this->fixture('pricing-gemini.html');
        $reference = $this->fixture('pricing-google-one.html');
        Http::fakeSequence(GeminiPricing::REFERENCE)->push($reference)->push(str_replace('19.99', '23.05', $reference))->push($reference);
        Http::fakeSequence(GeminiPricing::SOURCE)->push($html)->push(str_replace('19.99', '23.05', $html))
            ->push(str_replace('19.99', '25.00', $html));
        $check = '/admin/parsers/gemini.pricing/check';
        $this->post($check)->assertRedirect();
        $plan = Product::query()->where('slug', 'gemini')->firstOrFail()->plans()->where('slug', 'pro')->firstOrFail();
        Assert::same($plan->price_cents, 1999);
        $annual = Product::query()->where('slug', 'gemini')->firstOrFail()->plans()->where('slug', 'pro-1y')->firstOrFail();
        Assert::same($annual->price_cents, 19_999);
        Assert::same($annual->source->url, GeminiPricing::REFERENCE);
        $this->post($check)->assertRedirect();
        Assert::same($plan->refresh()->price_cents, 2305);
        $this->post($check)->assertRedirect();
        $this->assertDatabaseHas('parser_runs', ['parser_key' => 'gemini.pricing', 'status' => 'failed']);
        Assert::same($plan->refresh()->price_cents, 2305);
        $page = $this->page('/find/gemini/pro-1y')->assertOk();
        Assert::false(isset($page->merchants()['boloto']));
        Assert::false(isset($this->page('/find/gemini/pro')->assertOk()->merchants()['boloto']));
        $terms = $page->products()->firstOrFail('slug', 'gemini')['plans']->whereStrict('planId', $plan->plan_id);
        Assert::same($terms->pluck('months')->sort()->values()->all(), [1, 12]);
        $store = app(BolotoStore::class);
        $buttons = str_replace('1990 ₽ • нет в наличии', '1990 ₽ • 1 шт', $store->editableSnapshot());
        app(ParserRunner::class)->check($store, 'admin', $buttons);
        $offers = $this->page('/find/gemini/pro')->assertOk()->merchants()['boloto'];
        Assert::same(array_column($offers['items'], 'path'), ['/shops/boloto/gemini-pro']);
        Assert::same(array_column($offers['renewals'][$plan->id], 'months'), [1]);
        Assert::same($offers['renewals'][$annual->id], $offers['renewals'][$plan->id]);
        Assert::same($this->page('/find/gemini/pro-1y')->assertOk()->merchants()['boloto']['renewals'], $offers['renewals']);
        $this->page('/shops/boloto/gemini-pro-3-mes')->assertOk()
            ->assertViewHas('monthly', url('/find/gemini/pro'))->assertViewHas('annual', url('/find/gemini/pro-1y'));
    }

    #[Test]
    public function test_duplicate_tiers_and_foreign_currency_cannot_be_published_as_usd(): void
    {
        $registry = app(ParserRegistry::class);
        foreach ([
            ['gemini', 'data-tier-price="20x"', 'data-tier-price="5x"'],
            ['kimi', '"USD"', '"CNY"'],
            ['runway', '"ANN"', '"MON"'],
            ['opencode', '"USD"', '"EUR"'],
            ['cursor', '$2,000/yr', '$2,000/mo'],
            ['grok', '$80/yr', '$80/mo'],
            ['muse-ai', 'USD 20/month', 'USD 20/year'],
        ] as [$slug, $before, $after]) {
            $input = $this->fixture('pricing-'.$slug.($slug === 'kimi' ? '.json' : '.html'));
            Assert::string($input)->contains($before);
            try {
                ($registry->find($slug.'.pricing') ?? throw new \LogicException($slug))->parse(str_replace($before, $after, $input));
                Assert::fail('Принят некорректный ответ '.$slug);
            } catch (UnexpectedValueException $error) {
                Assert::notBlank($error->getMessage());
            }
        }
        Http::assertNothingSent();
    }

    #[Test]
    public function test_local_service_parsers_preserve_manual_prices_and_user_edits(): void
    {
        $this->seed(ExampleCatalogSeeder::class);
        $registry = app(ParserRegistry::class);
        Assert::instanceOf($registry->find('kling.pricing'), ManualPricing::class);
        Assert::instanceOf($registry->find('perplexity.pricing'), ManualPricing::class);
        $this->page('/find/kling')->assertOk()->assertSeeText('$8,80')->assertSeeText('$6,99')
            ->assertSeeText('$79,20')->assertSee('/find/kling/ultra-plus')->assertDontSee('href="'.url('/find/kling/ultra').'"', false);
        $this->page('/find/perplexity')->assertOk()->assertSeeText('$20')->assertSeeText('$2 000');
        $offers = $this->page('/find/perplexity/pro')->assertOk()->merchants()['boloto']['items'];
        Assert::same(array_column($offers, 'path'), ['/shops/boloto/perplexity-pro']);
        $plans = Product::query()->where('slug', 'kling')->firstOrFail()->plans();
        $pro = $plans->where('name', 'Pro')->firstOrFail();
        Assert::same($pro->channel, 'manual');
        Assert::same($pro->verified_on?->toDateString(), '2026-12-20');
        Assert::same($pro->price_cents, 3256);
        $pro->update(['price_cents' => 3400, 'is_published' => false]);
        $this->seed(ManualServicePricesSeeder::class);
        Assert::same($pro->refresh()->price_cents, 3400);
        Assert::false($pro->is_published);
        Http::assertNothingSent();
    }

    #[Test]
    public function test_embedded_prices_are_identified_in_the_admin_and_cli_previews_cannot_replace_them(): void
    {
        $this->seed(ExampleCatalogSeeder::class);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $parser = new KlingPricing;
        $runner = app(ParserRunner::class);
        $preview = str_replace('"price_cents":880', '"price_cents":999', $parser->localSnapshot());
        $result = $runner->check($parser, 'cli', $preview);
        Assert::same($result['records']['standard']['amount_minor'], 999);
        $this->artisan('parsers:sync', ['key' => $parser->key()])->assertSuccessful();
        $this->assertPublishedPlanPrice('kling', 'standard', 880);

        $this->post('/admin/parsers/kling.pricing/check')->assertRedirect();
        $this->assertDatabaseHas('parser_runs', [
            'parser_key' => $parser->key(), 'origin' => 'admin', 'record_count' => 8, 'source_url' => null, 'status' => 'unchanged',
        ]);
        $this->page('/admin/page/parsers?history=kling.pricing')->assertOk()
            ->assertSeeText('Цены внесены вручную на 20.12.2026')
            ->assertSeeText('Применить встроенные тарифы')->assertSeeText('Встроенные тарифы');
        Http::assertNothingSent();
    }
}
