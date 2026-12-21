<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductPlan;
use App\Parsers\ParserRegistry;
use App\Parsers\ParserRunner;
use App\Parsers\Services\GeminiPricing;
use App\Parsers\Services\KimiPricing;
use App\Parsers\Services\KlingPricing;
use App\Parsers\Support\ManualPricing;
use App\Parsers\Support\ServicePricing;
use Database\Seeders\Examples\ExampleCatalogSeeder;
use Database\Seeders\ManualServicePricesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use MoonShine\Laravel\Models\MoonshineUser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use UnexpectedValueException;

class ServicePricingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
    }

    /** @return array<string, array{int, string, int, string, string}> */
    public static function prices(): array
    {
        return [
            'gemini' => [6, 'gemini.ultra-20x.month', 19999, 'Ultra 20x', 'ultra-20x'],
            'runway' => [7, 'runway.standard.year', 14400, 'Standard (год)', 'standard-1y'],
            'opencode' => [2, 'opencode.go-plus.month', 4000, 'Go Plus', 'go-plus'],
            'grok' => [9, 'grok.super.year', 100000, 'Super (год)', 'super-1y'],
            'cursor' => [9, 'cursor.ultra.year', 200000, 'Ultra (год)', 'ultra-1y'],
            'kimi' => [9, 'kimi.pro.year', 37200, 'Pro (год)', 'pro-1y'],
            'muse-ai' => [2, 'muse-ai.power.month', 2000, 'Power', 'power'],
        ];
    }

    #[DataProvider('prices')]
    public function test_parser_publishes_only_complete_personal_prices(int $count, string $key, int $cents, string $title, string $path): void
    {
        $service = explode('.', $key)[0];
        $this->seed(ExampleCatalogSeeder::class);
        $parser = app(ParserRegistry::class)->find($service.'.pricing');
        $this->assertInstanceOf(ServicePricing::class, $parser);
        $this->assertSame($service, $parser->productSlug());
        $fixture = file_get_contents(__DIR__.'/../Fixtures/pricing-'.$service.($service === 'kimi' ? '.json' : '.html'));
        Http::fakeSequence($parser->sourceUrl())->push($fixture)->push($fixture)->push('<html>Unavailable</html>');
        if ($service === 'gemini') {
            $reference = file_get_contents(__DIR__.'/../Fixtures/pricing-google-one.html');
            Http::fakeSequence(GeminiPricing::REFERENCE)->push($reference)->push($reference);
        }
        $runner = app(ParserRunner::class);
        $result = $runner->check($parser, 'schedule');
        $this->assertSame('baseline', $result['status']);
        $this->assertFalse($result['sync']['error']);
        $this->assertCount($count, $result['records']);
        $this->assertSame($cents, $result['records'][$key]['amount_minor']);
        $this->assertSame('USD', $result['records'][$key]['currency']);
        $this->assertSame($title, $parser->catalogPlanName($key));
        $this->assertSame('unchanged', $runner->check($parser, 'schedule')['status']);
        $this->assertSame('failed', $runner->check($parser, 'schedule')['status']);
        $this->assertSame($count, Product::where('slug', $service)->firstOrFail()->plans()->where('channel', 'feed')->count());
        $this->assertDatabaseHas('plan_terms', [
            'product_id' => Product::where('slug', $service)->value('id'), 'price_cents' => $cents, 'slug' => $path, 'is_published' => true,
        ]);
        $this->get('/find/'.$service)->assertOk()->assertViewIs('plans')
            ->assertViewHas('services')->assertSee('/find/'.$service.'/'.$path);
        $this->get('/find/'.$service.'/'.$path)->assertOk()->assertViewHas('service', $service);
        $this->get('/find/'.$service.'?invoice=1')->assertOk()->assertViewIs('find')->assertViewHas('selectedPlan', null);
        Http::assertSentCount($service === 'gemini' ? 5 : 3);
        if ($service === 'kimi') {
            Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
                && $request->url() === KimiPricing::SOURCE
                && $request->hasHeader('Connect-Protocol-Version', '1')
                && ! $request->hasHeader('Authorization')
                && $request->data() === ['payment_channel' => 'PAYMENT_CHANNEL_UNSPECIFIED']);
        }
    }

    public function test_kimi_shows_legacy_names_beside_current_prices_without_creating_extra_plans(): void
    {
        $this->seed(ExampleCatalogSeeder::class);
        Http::fakeSequence(KimiPricing::SOURCE)->push(file_get_contents(__DIR__.'/../Fixtures/pricing-kimi.json'));
        $this->assertFalse(app(ParserRunner::class)->check(new KimiPricing, 'schedule')['sync']['error']);

        $this->get('/find/kimi')->assertOk()->assertSeeTextInOrder([
            'На месяц', 'Plus', 'Kimi MODERATO', '$19', 'Pro', 'Kimi ALLEGRETTO', '$39',
            'Max', 'Kimi ALLEGRO', '$99', 'Ultra', 'Kimi VIVACE', '$199',
            'На год', 'Plus', 'Kimi MODERATO', '$180', 'Pro', 'Kimi ALLEGRETTO', '$372',
            'Max', 'Kimi ALLEGRO', '$948', 'Ultra', 'Kimi VIVACE', '$1 908',
        ])->assertSeeText('недельный лимит Kimi Code');
        $catalog = $this->get('/find/kimi/plus')->assertOk()->viewData('products')->keyBy('slug');
        $plans = $catalog['kimi']['plans']->keyBy('path');
        $this->assertCount(9, $plans);
        $this->assertSame('MODERATO', $plans['/find/kimi/plus']['legacyName']);
        $this->assertSame('ALLEGRETTO', $plans['/find/kimi/pro-1y']['legacyName']);
        $this->assertNull($plans['/find/kimi/free']['legacyName']);
        $this->assertEmpty($catalog['chatgpt']['plans']->pluck('legacyName')->filter());
        Http::assertSentCount(1);
    }

    public function test_gemini_picker_without_extra_services_opens_from_the_homepage_through_the_https_proxy(): void
    {
        $this->seed(ExampleCatalogSeeder::class);
        $gemini = Product::where('slug', 'gemini')->firstOrFail();
        foreach (['месяц' => 'Pro', 'год' => 'Pro (год)'] as $period => $name) {
            ProductPlan::factory()->for($gemini)->create([
                'name' => $name, 'period' => $period, 'is_published' => true,
            ]);
        }

        $origin = 'https://preview.example.test';
        config(['app.url' => $origin]);
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->withHeader('X-Forwarded-Proto', 'https');
        $local = 'http://127.0.0.1:18643';
        $this->get($local.'/')->assertOk()->assertSee($origin.'/find/gemini');
        $this->from($origin.'/')->get($local.'/find/gemini')->assertOk()->assertViewIs('plans')
            ->assertViewHas('services', collect())
            ->assertSeeText('Тарифы Gemini')->assertDontSeeText('Услуги посредников')
            ->assertSee($origin.'/find/gemini/pro')->assertSee($origin.'/find/gemini/pro-1y');
        Http::assertNothingSent();
    }

    public function test_admin_refresh_updates_the_matching_price_and_rejects_an_incomplete_us_catalog(): void
    {
        $this->seed(ExampleCatalogSeeder::class);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $this->get('/admin/page/parsers')->assertOk()->assertSeeText('Тарифы Gemini')
            ->assertSeeText('Тарифы OpenCode')->assertSeeText('Тарифы Muse AI');
        $html = file_get_contents(__DIR__.'/../Fixtures/pricing-gemini.html');
        $reference = file_get_contents(__DIR__.'/../Fixtures/pricing-google-one.html');
        Http::fakeSequence(GeminiPricing::REFERENCE)->push($reference)->push(str_replace('19.99', '23.05', $reference))->push($reference);
        Http::fakeSequence(GeminiPricing::SOURCE)->push($html)->push(str_replace('19.99', '23.05', $html))
            ->push(str_replace('19.99', '25.00', $html));
        $check = '/admin/parsers/gemini.pricing/check';
        $this->post($check)->assertRedirect();
        $plan = Product::where('slug', 'gemini')->firstOrFail()->plans()->where('slug', 'pro')->firstOrFail();
        $this->assertSame(1999, $plan->price_cents);
        $annual = Product::where('slug', 'gemini')->firstOrFail()->plans()->where('slug', 'pro-1y')->firstOrFail();
        $this->assertSame(19999, $annual->price_cents);
        $this->assertSame(GeminiPricing::REFERENCE, $annual->source->url);
        $this->post($check)->assertRedirect();
        $this->assertSame(2305, $plan->refresh()->price_cents);
        $this->post($check)->assertRedirect();
        $this->assertDatabaseHas('parser_runs', ['parser_key' => 'gemini.pricing', 'status' => 'failed']);
        $this->assertSame(2305, $plan->refresh()->price_cents);
        $offers = $this->get('/find/gemini/pro')->assertOk()->viewData('merchants')['boloto'];
        $this->assertSame(['/shops/boloto/gemini-pro'], array_column($offers['items'], 'path'));
        $this->assertSame([1], array_column($offers['renewals'][$plan->id], 'months'));
        $this->assertSame($offers['renewals'][$plan->id], $offers['renewals'][$annual->id]);
        $this->assertSame($offers['renewals'], $this->get('/find/gemini/pro-1y')->assertOk()->viewData('merchants')['boloto']['renewals']);
        $this->get('/shops/boloto/gemini-pro-3-mes')->assertOk()
            ->assertViewHas('monthly', url('/find/gemini/pro'))->assertViewHas('annual', url('/find/gemini/pro-1y'));
    }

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
            $input = file_get_contents(__DIR__.'/../Fixtures/pricing-'.$slug.($slug === 'kimi' ? '.json' : '.html'));
            $this->assertStringContainsString($before, $input);
            try {
                $registry->find($slug.'.pricing')->parse(str_replace($before, $after, $input));
                $this->fail('Принят некорректный ответ '.$slug);
            } catch (UnexpectedValueException $error) {
                $this->assertNotEmpty($error->getMessage());
            }
        }
        Http::assertNothingSent();
    }

    public function test_local_service_parsers_preserve_manual_prices_and_user_edits(): void
    {
        $this->seed(ExampleCatalogSeeder::class);
        $registry = app(ParserRegistry::class);
        $this->assertInstanceOf(ManualPricing::class, $registry->find('kling.pricing'));
        $this->assertInstanceOf(ManualPricing::class, $registry->find('perplexity.pricing'));
        $this->get('/find/kling')->assertOk()->assertSeeText('$8,80')->assertSeeText('$6,99')
            ->assertSeeText('$79,20')->assertSee('/find/kling/ultra-plus')->assertDontSee('href="'.url('/find/kling/ultra').'"', false);
        $this->get('/find/perplexity')->assertOk()->assertSeeText('$20')->assertSeeText('$2 000');
        $offers = $this->get('/find/perplexity/pro')->assertOk()->viewData('merchants')['boloto']['items'];
        $this->assertSame(['/shops/boloto/perplexity-pro'], array_column($offers, 'path'));
        $plans = Product::where('slug', 'kling')->firstOrFail()->plans();
        $pro = $plans->where('name', 'Pro')->firstOrFail();
        $this->assertSame('manual', $pro->channel);
        $this->assertSame('2026-12-20', $pro->verified_on->toDateString());
        $this->assertSame(3256, $pro->price_cents);
        $pro->update(['price_cents' => 3400, 'is_published' => false]);
        $this->seed(ManualServicePricesSeeder::class);
        $this->assertSame(3400, $pro->refresh()->price_cents);
        $this->assertFalse($pro->is_published);
        Http::assertNothingSent();
    }

    public function test_embedded_prices_are_identified_in_the_admin_and_cli_previews_cannot_replace_them(): void
    {
        $this->seed(ExampleCatalogSeeder::class);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $parser = new KlingPricing;
        $runner = app(ParserRunner::class);
        $preview = str_replace('"price_cents":880', '"price_cents":999', $parser->localSnapshot());
        $result = $runner->check($parser, 'cli', $preview);
        $this->assertSame(999, $result['records']['standard']['amount_minor']);
        $this->artisan('parsers:sync', ['key' => $parser->key()])->assertSuccessful();
        $this->assertPublishedPlanPrice('kling', 'standard', 880);

        $this->post('/admin/parsers/kling.pricing/check')->assertRedirect();
        $this->assertDatabaseHas('parser_runs', [
            'parser_key' => $parser->key(), 'origin' => 'admin', 'record_count' => 8, 'source_url' => null, 'status' => 'unchanged',
        ]);
        $this->get('/admin/page/parsers?history=kling.pricing')->assertOk()
            ->assertSeeText('Цены внесены вручную на 20.12.2026')
            ->assertSeeText('Применить встроенные тарифы')->assertSeeText('Встроенные тарифы');
        Http::assertNothingSent();
    }
}
