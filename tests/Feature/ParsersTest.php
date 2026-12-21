<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Merchants\MerchantOfferLinks;
use App\Models\Product;
use App\Models\ProductPlan;
use App\Models\User;
use App\Parsers\Cards\AltynCardRules;
use App\Parsers\Cards\AltynCardTerms;
use App\Parsers\Contracts\CatalogParser;
use App\Parsers\Contracts\LocalParser;
use App\Parsers\Contracts\MerchantParser;
use App\Parsers\Merchants\LachugaStore;
use App\Parsers\ParserRegistry;
use App\Parsers\ParserRunner;
use App\Parsers\Rates\CbrUsdRate;
use App\Parsers\Services\ClaudeSubscriptionPricing;
use App\Parsers\Services\CodexPricing;
use App\Parsers\Services\GeminiPricing;
use App\Parsers\Services\SunoUsagePlans;
use App\Parsers\Support\ServicePricing;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use MoonShine\Laravel\Models\MoonshineUser;
use Tests\TestCase;

class ParsersTest extends TestCase
{
    use RefreshDatabase;

    private const PAGE = '/admin/page/parsers';

    private const CHECK = '/admin/parsers/suno.usage-plans/check';

    private const ALTYN_CHECK = '/admin/parsers/services/altyn/check';

    private const CLAUDE_CHECK = '/admin/parsers/claude.subscription-pricing/check';

    private const CODEX_PAGE = <<<'HTML'
        <script type="application/json" id="classic-page-data">
        {"page":{"slug":"codex/pricing","sections":[{"component":{"chatGPTPricingCards":[
            {"name":"Free","prices":[{"priceToken":"chatgpt.free","description":"в месяц","amount":"0 €"}]},
            {"name":"Plus","prices":[{"priceToken":"chatgpt.plus","description":"в месяц","amount":"23 €"}]},
            {"name":"Go","prices":[{"priceToken":"chatgpt.go","description":" в месяц","amount":"8 €"}]},
            {"name":"Pro","prices":[{"priceToken":"chatgpt.pro.5x","description":"в месяц","amount":"103 €","priceHeader":"От"}]}
        ]}}]}}
        </script>
        HTML;

    private const CODEX_USD = <<<'MDX'
        <PricingCard name="Free" price="$0" interval="/month"></PricingCard>
        <PricingCard name="Go" price="$8" interval="/month"></PricingCard>
        <PricingCard name="Plus" price="$20" interval="/month"></PricingCard>
        <PricingCard name="Pro" priceEyebrow="From" price="$100" interval="/month">
          - Plans at $100, $200, or $500 USD per month
        </PricingCard>
        <PricingCard name="API Key" price="" interval=""></PricingCard>
        <PricingCard name="Business" price="$20" interval="/ user / month*"></PricingCard>
        MDX;

    private const CLAUDE_US = <<<'JSON'
        {
            "country":"US","currency":"USD","tax_display":{"show_included":false},
            "plans":{
                "pro_monthly":{"amount_minor":2000,"interval":"month","currency":"USD"},
                "pro_annual":{"amount_minor":20000,"interval":"year","currency":"USD"},
                "max_5x_monthly":{"amount_minor":10000,"interval":"month","currency":"USD"},
                "max_20x_monthly":{"amount_minor":20000,"interval":"month","currency":"USD"}
            }
        }
        JSON;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    private function snapshot(int $monthly = 10, bool $reverse = false): string
    {
        $plans = [];
        foreach (['free' => [0, 0], 'pro' => [$monthly, 96], 'premier' => [30, 288], 'artist' => [120, 1200]] as $key => [$month, $year]) {
            $plans[] = [
                'plan_key' => $key,
                'monthly_price_usd' => $month,
                'annual_price_usd' => $year,
                'prices' => $key === 'free' ? [] : [
                    ['currency' => 'USD', 'period_type' => 'month', 'price' => $month],
                    ['currency' => 'USD', 'period_type' => 'year', 'price' => $year],
                    ['currency' => 'EUR', 'period_type' => 'month', 'price' => 9],
                    ['currency' => 'EUR', 'period_type' => 'year', 'price' => 86.4],
                ],
            ];
        }

        return json_encode([
            'plans' => $reverse ? array_reverse($plans) : $plans,
            'metadata' => 'private raw data',
        ], JSON_THROW_ON_ERROR);
    }

    public function test_parser_page_and_download_are_restricted_to_administrators(): void
    {
        Http::fake();
        $this->get(self::PAGE)->assertRedirectToRoute('moonshine.login');
        $this->post(self::ALTYN_CHECK)->assertRedirectToRoute('moonshine.login');
        $this->actingAs(User::factory()->create(), 'web')
            ->post(self::CHECK)
            ->assertRedirectToRoute('moonshine.login');
        $this->post(self::ALTYN_CHECK)->assertRedirectToRoute('moonshine.login');
        Http::assertNothingSent();
        $this->assertDatabaseCount('parser_runs', 0);
    }

    public function test_one_service_card_contains_both_altyn_sources_and_their_own_actions(): void
    {
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $page = $this->get(self::PAGE)->assertOk();
        $document = HTMLDocument::createFromString($page->getContent(), LIBXML_NOERROR, 'UTF-8');
        $card = $document->querySelector('article#parsers-altyn');

        $this->assertNotNull($card);
        $this->assertSame('Алтын', $card->querySelector('h2')->textContent);
        $this->assertCount(1, $document->querySelectorAll('form[action$="'.self::ALTYN_CHECK.'"]'));
        $this->assertCount(2, $card->querySelectorAll('.badge-status'));
        foreach (['altyn.card-rules', 'altyn.card-terms'] as $key) {
            $this->assertNotNull($card->querySelector('form[action$="/admin/parsers/'.$key.'/check"]'));
            $this->assertNotNull($card->querySelector('a[href$="?history='.$key.'#parser-history"]'));
        }
        $page->assertSeeText('Проверить всё')->assertDontSee('/admin/parsers/services/suno/check');
    }

    public function test_checking_a_service_runs_only_its_registered_sources_and_returns_to_its_card(): void
    {
        $this->fakeAltynSources();
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');

        $this->post('/admin/parsers/services/unknown/check')->assertNotFound();
        Http::assertNothingSent();
        $this->post(self::ALTYN_CHECK, ['keys' => ['suno.usage-plans']])
            ->assertRedirect(self::PAGE.'#parsers-altyn');

        $this->get(self::PAGE)->assertOk()->assertSeeText('Успешно проверено 2 из 2.');
        $this->assertDatabaseCount('parser_runs', 2);
        foreach (['altyn.card-rules', 'altyn.card-terms'] as $key) {
            $this->assertDatabaseHas('parser_runs', ['parser_key' => $key, 'origin' => 'admin', 'status' => 'baseline']);
        }
        Http::assertSentCount(6);
    }

    public function test_unavailable_rules_do_not_block_the_card_terms_or_hide_the_failure(): void
    {
        $this->fakeAltynSources(rulesStatus: 503);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');

        $this->post(self::ALTYN_CHECK)->assertRedirect(self::PAGE.'#parsers-altyn');

        $this->get(self::PAGE)->assertOk()
            ->assertSeeTextInOrder(['Успешно проверено 1 из 2.', 'С ошибками — 1.', 'Правила карты и подписок', 'HTTP 503', 'Условия виртуальной карты USD', 'Первая загрузка']);
        $this->assertDatabaseHas('parser_runs', ['parser_key' => AltynCardRules::KEY, 'status' => 'failed']);
        $this->assertDatabaseHas('parser_runs', ['parser_key' => 'altyn.card-terms', 'status' => 'baseline']);
        Http::assertSentCount(6);
    }

    public function test_group_check_skips_a_busy_source_and_reports_it_separately(): void
    {
        $this->fakeAltynSources();
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');

        Cache::lock('parser:'.AltynCardRules::KEY, 60)->get(function (): void {
            $this->post(self::ALTYN_CHECK)->assertRedirect(self::PAGE.'#parsers-altyn');
        });

        $this->get(self::PAGE)->assertOk()->assertSeeText('Уже выполняются — 1.')
            ->assertSeeText('Этот парсер уже выполняет проверку.');
        $this->assertDatabaseMissing('parser_runs', ['parser_key' => AltynCardRules::KEY]);
        $this->assertDatabaseHas('parser_runs', ['parser_key' => 'altyn.card-terms', 'status' => 'baseline']);
        Http::assertSentCount(5);
    }

    public function test_nested_parsers_keep_their_history_keys_and_service_groups(): void
    {
        $registry = app(ParserRegistry::class);
        $this->assertSame([], $registry->errors());
        $groups = $registry->byService();
        $services = [
            'claude' => 'claude.subscription-pricing', 'chatgpt' => 'codex.pricing',
            'cursor' => 'cursor.pricing', 'gemini' => 'gemini.pricing', 'grok' => 'grok.pricing',
            'kimi' => 'kimi.pricing', 'muse-ai' => 'muse-ai.pricing', 'opencode' => 'opencode.pricing',
            'kling' => 'kling.pricing', 'perplexity' => 'perplexity.pricing',
            'runway' => 'runway.pricing', 'suno' => 'suno.usage-plans',
        ];
        foreach ($services as $slug => $key) {
            $this->assertInstanceOf(CatalogParser::class, $registry->find($key));
            $this->assertSame($registry->find($key), $groups[$slug][$key]);
        }

        $this->assertInstanceOf(LocalParser::class, $groups['boloto']['boloto.catalog']);
        $this->assertInstanceOf(MerchantParser::class, $groups['boloto']['boloto.catalog']);
        $this->assertInstanceOf(MerchantParser::class, $groups['lachuga']['lachuga.catalog']);
        $this->assertNotInstanceOf(LocalParser::class, $groups['lachuga']['lachuga.catalog']);
        $this->assertInstanceOf(AltynCardRules::class, $groups['altyn']['altyn.card-rules']);
        $this->assertInstanceOf(AltynCardTerms::class, $groups['altyn']['altyn.card-terms']);
        $this->assertInstanceOf(CbrUsdRate::class, $groups['usd-rub']['cbr.usd']);
        $this->assertDatabaseCount('parser_runs', 0);
        Http::assertNothingSent();
    }

    public function test_discovery_works_before_the_first_run_and_links_the_service_by_slug(): void
    {
        $this->assertInstanceOf(SunoUsagePlans::class, app(ParserRegistry::class)->find('suno.usage-plans'));
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $this->get('/admin')->assertOk()->assertSeeText('Парсеры')->assertSee(self::PAGE);
        $this->get(self::PAGE)->assertOk()->assertSeeText('Не найден в каталоге');
        Product::factory()->create(['name' => 'Музыка Suno', 'slug' => 'suno']);
        $this->get(self::PAGE)->assertOk()->assertSeeText('Тарифы Suno')
            ->assertSeeText('Музыка Suno')->assertSeeText('Ожидает проверки')
            ->assertSeeText('Проверить сейчас')->assertDontSee('type="file"', false)
            ->assertSee(SunoUsagePlans::SOURCE)->assertSee(self::CHECK);
        $this->assertDatabaseCount('parser_runs', 0);
    }

    public function test_changed_data_has_a_different_timestamp_from_a_check_and_survives_a_failure(): void
    {
        Http::fakeSequence(SunoUsagePlans::SOURCE)
            ->push($this->snapshot())
            ->push($this->snapshot(11))
            ->push($this->snapshot(11, true))
            ->push('{')
            ->push($this->snapshot(11));
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $product = Product::factory()->create(['slug' => 'suno']);
        $plan = ProductPlan::factory()->for($product)->create(['name' => 'Pro', 'price_cents' => 999]);

        $this->travelTo(Carbon::parse('2026-12-01 10:00:00', 'UTC'));
        $this->post(self::CHECK)->assertRedirect(self::PAGE.'?history=suno.usage-plans');
        $this->get(self::PAGE)->assertOk()->assertSeeText('Изменений не было');
        $this->travel(1)->hour();
        $this->post(self::CHECK)->assertRedirect();
        $this->travel(1)->hour();
        $this->post(self::CHECK)->assertRedirect();
        $this->travel(1)->hour();
        $this->post(self::CHECK)->assertRedirect();

        $this->assertSame(['baseline', 'changed', 'unchanged', 'failed'], DB::table('parser_runs')->orderBy('id')->pluck('status')->all());
        $this->assertSame(2, DB::table('parser_runs')->whereNotNull('snapshot')->count());
        $this->assertStringNotContainsString('private raw data', DB::table('parser_runs')->value('snapshot'));
        $this->assertSame(999, $plan->fresh()->price_cents);
        $this->get(self::PAGE)->assertOk()
            ->assertSeeTextInOrder(['Последняя проверка', '01.12.2026 18:00:00', 'Последняя успешная', '01.12.2026 17:00:00', 'Изменение данных', '01.12.2026 16:00:00'])
            ->assertSeeText('Некорректный JSON');
        $this->get(self::PAGE.'?history=suno.usage-plans')->assertOk()
            ->assertSeeText('suno.pro.month')->assertDontSeeText('suno.pro.year')->assertSeeText('Без изменений');
        $this->travel(1)->hour();
        $this->post(self::CHECK)->assertRedirect();
        $this->get(self::PAGE)->assertOk()->assertSeeText('Без изменений')->assertSeeText('01.12.2026 16:00:00');
        Http::assertSentCount(5);
    }

    public function test_only_the_registered_source_can_supply_the_json(): void
    {
        Http::fake([SunoUsagePlans::SOURCE => Http::response($this->snapshot())]);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $this->post('/admin/parsers/not-registered/check')->assertNotFound();
        Http::assertNothingSent();
        $this->post(self::CHECK, [
            'url' => 'https://other.example.test',
            'snapshot' => UploadedFile::fake()->createWithContent('invalid.json', '{'),
        ])->assertRedirect();
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->url() === SunoUsagePlans::SOURCE
            && $request->method() === 'GET' && $request->hasHeader('Accept', 'application/json'));
        $this->assertDatabaseHas('parser_runs', ['status' => 'baseline', 'origin' => 'admin', 'record_count' => 7]);
    }

    public function test_download_failures_are_logged_and_do_not_replace_the_last_successful_data(): void
    {
        Http::fakeSequence(SunoUsagePlans::SOURCE)
            ->push($this->snapshot())
            ->pushStatus(302, ['Location' => 'https://other.example.test'])
            ->pushStatus(429)
            ->pushFailedConnection()
            ->push('')
            ->push(str_repeat('x', 2 * 1024 * 1024 + 1))
            ->push($this->snapshot());
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $this->post(self::CHECK)->assertRedirect();
        foreach (['HTTP 302', 'HTTP 429', 'Не удалось подключиться', 'пустой ответ', 'превышает 2 МБ'] as $message) {
            $this->post(self::CHECK)->assertRedirect();
            $entry = DB::table('parser_runs')->latest('id')->first();
            $this->assertSame('failed', $entry->status);
            $this->assertStringContainsString($message, $entry->error);
            $this->assertNull($entry->snapshot);
        }
        $this->post(self::CHECK)->assertRedirect();
        $this->assertSame('unchanged', DB::table('parser_runs')->latest('id')->value('status'));
        $this->assertSame(1, DB::table('parser_runs')->whereNotNull('snapshot')->count());
    }

    public function test_parallel_checks_skip_the_download_while_the_same_parser_is_running(): void
    {
        $this->fakeServicePrices();
        Http::fakeSequence(LachugaStore::SOURCE)->pushFile(__DIR__.'/../Fixtures/lachuga.html');
        $this->fakeAltynSources();
        Http::fake([
            CbrUsdRate::SOURCE.'*' => Http::response($this->usdQuote()),
            ClaudeSubscriptionPricing::SOURCE => Http::response(self::CLAUDE_US),
            CodexPricing::SOURCE => Http::response(self::CODEX_PAGE),
            CodexPricing::REFERENCE => Http::response(self::CODEX_USD),
        ]);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        Cache::lock('parser:suno.usage-plans', 60)->get(function (): void {
            $this->post(self::CHECK)->assertRedirect()->assertSessionHas('parser_busy');
            $this->artisan('parsers:refresh')->assertFailed();
        });
        Http::assertSentCount(19);
        $this->assertDatabaseMissing('parser_runs', ['parser_key' => 'suno.usage-plans']);
        $this->assertDatabaseHas('parser_runs', ['parser_key' => 'codex.pricing', 'status' => 'baseline']);
        $this->assertDatabaseHas('parser_runs', ['parser_key' => 'claude.subscription-pricing', 'status' => 'baseline']);
    }

    private function fakeAltynSources(int $rulesStatus = 200): void
    {
        Http::fakeSequence(AltynCardRules::SOURCE)->pushFile(__DIR__.'/../Fixtures/altyn-rules.html', $rulesStatus);
        foreach ([
            AltynCardTerms::SOURCE => 'card',
            AltynCardTerms::REFERENCE => 'faq',
            AltynCardTerms::SECONDARY_SOURCE => 'card',
            AltynCardTerms::SECONDARY_REFERENCE => 'faq',
            AltynCardTerms::ARTICLE => 'limits',
        ] as $url => $file) {
            Http::fakeSequence($url)->pushFile(__DIR__.'/../Fixtures/altyn-'.$file.'.html');
        }
    }

    private function usdQuote(): string
    {
        return str_replace('19.12.2026', now('Europe/Moscow')->format('d.m.Y'), file_get_contents(__DIR__.'/../Fixtures/cbr-usd.xml'));
    }

    private function fakeServicePrices(): void
    {
        Http::fakeSequence(GeminiPricing::REFERENCE)->pushFile(__DIR__.'/../Fixtures/pricing-google-one.html');
        foreach (app(ParserRegistry::class)->all() as $parser) {
            if ($parser instanceof ServicePricing) {
                $extension = $parser::ACCEPT === 'application/json' ? 'json' : 'html';
                Http::fakeSequence($parser->sourceUrl())->pushFile(__DIR__.'/../Fixtures/pricing-'.$parser->productSlug().'.'.$extension);
            }
        }
    }

    public function test_the_scheduler_and_console_fetch_the_same_source_and_share_the_history(): void
    {
        $this->fakeServicePrices();
        Http::fakeSequence(LachugaStore::SOURCE)->pushFile(__DIR__.'/../Fixtures/lachuga.html');
        Http::fakeSequence(CbrUsdRate::SOURCE.'*')->push($this->usdQuote());
        $this->fakeAltynSources();
        Http::fakeSequence(SunoUsagePlans::SOURCE)->push($this->snapshot())->push($this->snapshot());
        Http::fakeSequence(ClaudeSubscriptionPricing::SOURCE)->push(self::CLAUDE_US);
        Http::fakeSequence(CodexPricing::SOURCE)->push(self::CODEX_PAGE);
        Http::fakeSequence(CodexPricing::REFERENCE)->push(self::CODEX_USD);
        $this->artisan('parsers:refresh')->assertSuccessful();
        $this->artisan('parsers:check', ['key' => 'suno.usage-plans'])->assertSuccessful();
        Http::assertSentCount(21);
        $this->assertDatabaseHas('parser_runs', ['parser_key' => LachugaStore::KEY, 'status' => 'baseline', 'origin' => 'schedule', 'record_count' => 6]);
        $this->assertDatabaseHas('parser_runs', ['parser_key' => AltynCardRules::KEY, 'status' => 'baseline', 'origin' => 'schedule']);
        $this->assertDatabaseHas('parser_runs', ['parser_key' => 'cbr.usd', 'status' => 'baseline', 'origin' => 'schedule', 'catalog_sync' => null]);
        $this->assertDatabaseHas('parser_runs', ['parser_key' => 'altyn.card-terms', 'status' => 'baseline', 'origin' => 'schedule', 'catalog_sync' => null]);
        $this->assertDatabaseHas('parser_runs', ['parser_key' => 'codex.pricing', 'status' => 'baseline', 'origin' => 'schedule', 'record_count' => 6]);
        $this->assertDatabaseHas('parser_runs', ['parser_key' => 'suno.usage-plans', 'status' => 'baseline', 'origin' => 'schedule']);
        $this->assertDatabaseHas('parser_runs', ['parser_key' => 'claude.subscription-pricing', 'status' => 'baseline', 'origin' => 'schedule', 'record_count' => 4]);
        $this->assertDatabaseHas('parser_runs', ['parser_key' => 'suno.usage-plans', 'status' => 'unchanged', 'origin' => 'cli']);
        $this->assertDatabaseCount('product_plans', 48);
        $this->assertDatabaseCount('plan_terms', 74);
        $this->assertDatabaseCount('sources', 23);
        $this->assertSame(61, ProductPlan::where('channel', 'feed')->count());
        $this->assertSame(74, ProductPlan::where('is_published', true)->count());
        $catalog = $this->withoutVite()->get('/find')->assertOk()->viewData('products')->keyBy('slug');
        $this->assertCount(4, $catalog['claude']['plans']);
        $this->assertCount(6, $catalog['chatgpt']['plans']);
        $this->assertCount(7, $catalog['suno']['plans']);
        $this->assertSame('0.00', $catalog['chatgpt']['plans']->firstWhere('name', 'Free')['amount']);
        $this->assertSame('96.00', $catalog['suno']['plans']->firstWhere('name', 'Pro (год)')['amount']);
        $this->assertDatabaseMissing('product_plans', ['slug' => 'max-5x']);
        $this->assertDatabaseMissing('product_plans', ['slug' => 'max-5x-1m']);
        $this->assertArrayNotHasKey('referenceInvoice', $catalog['claude']['plans']->firstWhere('name', 'Max'));
        $this->assertSame(['EUR' => 900], $catalog['suno']['plans']->firstWhere('name', 'Pro')['regionalPrices']);
        $this->assertSame(['EUR' => 8640], $catalog['suno']['plans']->firstWhere('name', 'Pro (год)')['regionalPrices']);
        $this->assertPublishedPlanPrice('claude', 'max', 10000);
        $this->assertPublishedPlanPrice('claude', 'pro-1y', 20000, 12);
        $this->assertPublishedPlanPrice('suno', 'pro-1y', 9600, 12);
        $this->assertPublishedPlanPrice('chatgpt', 'free', 0);
        $this->assertPublishedPlanPrice('chatgpt', 'plus', 2000);
        $this->assertTrue(MerchantOfferLinks::forShop('boloto')->where(['offer_key' => 'chatgpt-pro', 'match_kind' => 'direct'])->exists());
        $this->assertDatabaseCount('card_plans', 6);
        $this->assertDatabaseHas('exchange_rates', ['kind' => 'official', 'currency' => 'USD']);
        $this->assertDatabaseHas('exchange_rates', ['kind' => 'estimate', 'currency' => 'USD']);
        $runs = DB::table('parser_runs')->where('origin', 'schedule')->orderBy('id')->pluck('parser_key')->all();
        $this->assertSame(['boloto.catalog', 'lachuga.catalog', 'altyn.card-rules', 'altyn.card-terms', 'cbr.usd'], array_slice($runs, 12));
        $count = DB::table('plan_prices')->count();
        $this->artisan('parsers:sync')->assertSuccessful();
        $this->assertDatabaseCount('plan_prices', $count);
        $this->assertDatabaseCount('product_plans', 48);
        $this->assertDatabaseCount('plan_terms', 74);
        $this->assertDatabaseCount('sources', 23);
        Http::assertSentCount(21);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $this->get(self::PAGE.'?history=suno.usage-plans')->assertOk()->assertSeeText('По расписанию');
    }

    public function test_codex_checks_both_sources_and_keeps_regional_prices_separate_from_usd(): void
    {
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
        $this->get(self::PAGE)->assertOk()->assertSeeText('Тарифы Codex')->assertSeeText('ChatGPT / Codex')
            ->assertSee(CodexPricing::SOURCE)->assertSee(CodexPricing::REFERENCE);
        $this->post('/admin/parsers/codex.pricing/check')->assertRedirect($history);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://chatgpt.com/ru-RU/codex/pricing/'
            && $request->hasHeader('Accept', 'text/html'));
        Http::assertSent(fn (Request $request): bool => $request->url() === CodexPricing::REFERENCE
            && $request->hasHeader('Accept', 'text/markdown'));
        $this->assertDatabaseHas('parser_runs', [
            'origin' => 'admin', 'parser_key' => 'codex.pricing', 'product_slug' => 'chatgpt',
            'source_url' => CodexPricing::SOURCE, 'reference_url' => CodexPricing::REFERENCE, 'record_count' => 6,
        ]);
        $prices = json_decode(DB::table('parser_runs')->value('snapshot'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(2000, $prices['chatgpt.plus.month']['amount_minor']);
        $this->assertSame('USD', $prices['chatgpt.plus.month']['currency']);
        $this->assertSame('EUR', $prices['chatgpt.plus.month']['page_price']['currency']);
        $this->assertSame(2300, $prices['chatgpt.plus.month']['page_price']['amount_minor']);
        $this->assertTrue($prices['chatgpt.pro_100.month']['page_price']['is_minimum']);
        $this->assertNull($prices['chatgpt.pro_200.month']['page_price']);
        $this->assertSame(50000, $prices['chatgpt.pro_500.month']['amount_minor']);
        $this->post('/admin/parsers/codex.pricing/check')->assertRedirect($history);
        $this->get($history)->assertOk()->assertSeeText('HTTP 503');
        $this->post('/admin/parsers/codex.pricing/check')->assertRedirect($history);
        $this->post('/admin/parsers/codex.pricing/check')->assertRedirect($history);
        $this->assertSame(['baseline', 'failed', 'unchanged', 'changed'], DB::table('parser_runs')->orderBy('id')->pluck('status')->all());
        $this->assertSame(2, DB::table('parser_runs')->whereNotNull('snapshot')->count());
        $this->get($history)->assertOk()->assertSeeText('chatgpt.plus.month')->assertSeeText('learn.chatgpt.com');
        $this->assertSame(1900, $plan->fresh()->price_cents);
        Http::assertSentCount(8);
    }

    public function test_a_change_only_to_a_local_price_is_published_without_changing_usd_or_creating_a_plan(): void
    {
        Product::factory()->create(['slug' => 'suno']);
        $snapshot = json_decode($this->snapshot(), true, flags: JSON_THROW_ON_ERROR);
        $snapshot['plans'][1]['prices'][2]['price'] = 9.25;
        Http::fakeSequence(SunoUsagePlans::SOURCE)->push($this->snapshot())->push($snapshot);
        $runner = app(ParserRunner::class);
        $parser = app(SunoUsagePlans::class);
        $runner->check($parser, 'schedule');
        $plan = ProductPlan::where('slug', 'pro')->firstOrFail();
        $this->assertSame(['EUR' => 900], $plan->regional_prices);

        $result = $runner->check($parser, 'schedule');
        $this->assertSame('changed', $result['status']);
        $this->assertFalse($result['sync']['error']);
        $this->assertSame(['EUR' => 925], $plan->refresh()->regional_prices);
        $this->assertSame(1000, $plan->price_cents);
        $this->assertDatabaseCount('plan_terms', 7);
    }

    public function test_the_admin_can_edit_a_synchronized_free_plan_without_changing_its_zero_price(): void
    {
        Product::factory()->create(['slug' => 'suno']);
        Http::fake([SunoUsagePlans::SOURCE => Http::response($this->snapshot())]);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $this->post(self::CHECK)->assertRedirect();
        $free = ProductPlan::where('slug', 'free')->firstOrFail();
        $this->putJson('/admin/resource/product-plan-resource/crud/'.$free->id, [
            'name' => 'Бесплатный', 'price_usd' => '0.00', 'product_id' => $free->product_id,
            'source_id' => $free->source_id, 'period' => $free->period, 'is_published' => 0,
        ])->assertSuccessful();
        $this->artisan('parsers:sync', ['key' => 'suno.usage-plans'])->assertSuccessful();
        $this->assertDatabaseCount('plan_terms', 7);
        $this->assertSame('Бесплатный', $free->refresh()->name);
        $this->assertSame(0, $free->price_cents);
        $this->assertFalse($free->is_published);
    }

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
        $this->get(self::PAGE)->assertOk()->assertSeeText('Тарифы Claude')
            ->assertSeeText('Сервис Claude')->assertSee(ClaudeSubscriptionPricing::SOURCE);
        $this->post(self::CLAUDE_CHECK)->assertRedirect($history);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://claude.ai/api/billing/subscription_pricing?country=US'
            && $request->method() === 'GET' && $request->hasHeader('Accept', 'application/json'));
        $this->assertDatabaseHas('parser_runs', [
            'parser_key' => 'claude.subscription-pricing', 'status' => 'baseline', 'source_url' => ClaudeSubscriptionPricing::SOURCE,
            'fallback_reason' => null, 'record_count' => 4,
        ]);
        $this->post(self::CLAUDE_CHECK)->assertRedirect($history);
        Http::assertSentCount(3);
        Http::assertSent(fn (Request $request): bool => $request->url() === ClaudeSubscriptionPricing::PRICING_PAGE
            && $request->hasHeader('Accept', 'text/html'));
        $this->assertDatabaseHas('parser_runs', [
            'status' => 'unchanged', 'source_url' => ClaudeSubscriptionPricing::PRICING_PAGE, 'snapshot' => null,
        ]);
        $this->get($history)->assertOk()->assertSeeText('HTTP 403')
            ->assertSee(ClaudeSubscriptionPricing::PRICING_PAGE)->assertSeeText('Без изменений');
        $this->post(self::CLAUDE_CHECK)->assertRedirect($history);
        $this->get(self::PAGE)->assertOk()->assertDontSeeText('HTTP 403');
        $this->get($history)->assertOk()->assertSeeText('claude.pro.month')->assertSeeText('Данные изменились');
        Http::assertSentCount(4);
    }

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
        $this->assertSame(['baseline', 'failed', 'failed', 'unchanged'], DB::table('parser_runs')->orderBy('id')->pluck('status')->all());
        $this->assertSame(1, DB::table('parser_runs')->whereNotNull('snapshot')->count());
        Http::assertSentCount(5);
    }

    public function test_rechecking_a_local_snapshot_offline_records_no_changes(): void
    {
        Http::fake();
        $file = UploadedFile::fake()->createWithContent('plans.json', $this->snapshot());
        $args = ['key' => 'suno.usage-plans', 'snapshot' => $file->getRealPath()];
        $this->artisan('parsers:check', $args)->assertSuccessful();
        $this->artisan('parsers:check', $args)->assertSuccessful();
        Http::assertNothingSent();
        $this->assertSame(['baseline', 'unchanged'], DB::table('parser_runs')->where('origin', 'cli')->orderBy('id')->pluck('status')->all());
    }
}
