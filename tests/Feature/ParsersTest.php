<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Merchants\MerchantOfferLinks;
use App\Models\Product;
use App\Models\ProductPlan;
use App\Models\User;
use App\Parsers\Cards\Altyn;
use App\Parsers\Cards\AltynRules;
use App\Parsers\Cards\Kartli;
use App\Parsers\Cards\Pipl;
use App\Parsers\Cards\Zarub;
use App\Parsers\CatalogRefresh;
use App\Parsers\Contracts\CatalogParser;
use App\Parsers\Contracts\LocalParser;
use App\Parsers\Contracts\MerchantParser;
use App\Parsers\Merchants\LachugaStore;
use App\Parsers\ParserRegistry;
use App\Parsers\Rates\CbrUsdRate;
use App\Parsers\Services\ClaudeSubscriptionPricing;
use App\Parsers\Services\CodexPricing;
use App\Parsers\Services\GeminiPricing;
use App\Parsers\Services\SunoUsagePlans;
use App\Parsers\Support\ServicePricing;
use Dom\HTMLDocument;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Laratesto\Attribute\RefreshDatabase;
use MoonShine\Laravel\Models\MoonshineUser;
use RuntimeException;
use Testo\Assert;
use Testo\Test;

#[RefreshDatabase]
class ParsersTest extends ParserTestCase
{
    #[Test]
    public function test_parser_page_and_download_are_restricted_to_administrators(): void
    {
        Http::fake();
        $this->page(self::PAGE)->assertRedirect(route('moonshine.login'));
        $this->post(self::ALTYN_CHECK)->assertRedirect(route('moonshine.login'));
        $this->actingAs(User::factory()->create(), 'web')
            ->post(self::CHECK)
            ->assertRedirect(route('moonshine.login'));
        $this->post(self::ALTYN_CHECK)->assertRedirect(route('moonshine.login'));
        Http::assertNothingSent();
        $this->assertDatabaseCount('parser_runs', 0);
    }

    #[Test]
    public function test_one_service_card_contains_both_altyn_sources_and_their_own_actions(): void
    {
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $page = $this->page(self::PAGE)->assertOk();
        $document = HTMLDocument::createFromString($page->html(), LIBXML_NOERROR, 'UTF-8');
        $card = $document->querySelector('article#parsers-altyn');

        Assert::notNull($card);
        Assert::same($card->querySelector('h2')?->textContent, 'Алтын');
        Assert::count($document->querySelectorAll('form[action$="'.self::ALTYN_CHECK.'"]'), 1);
        Assert::count($card->querySelectorAll('.badge-status'), 2);
        foreach (['altyn.card-rules', 'altyn.card-terms'] as $key) {
            Assert::notNull($card->querySelector('form[action$="/admin/parsers/'.$key.'/check"]'));
            Assert::notNull($card->querySelector('a[href$="?history='.$key.'#parser-history"]'));
        }
        $page->assertSeeText('Проверить всё')->assertDontSee('/admin/parsers/services/suno/check');
    }

    #[Test]
    public function test_checking_a_service_runs_only_its_registered_sources_and_returns_to_its_card(): void
    {
        $this->fakeAltynSources();
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');

        $this->post('/admin/parsers/services/unknown/check')->assertNotFound();
        Http::assertNothingSent();
        $this->post(self::ALTYN_CHECK, ['keys' => ['suno.usage-plans']])
            ->assertRedirect(self::PAGE.'#parsers-altyn');

        $this->page(self::PAGE)->assertOk()->assertSeeText('Успешно проверено 2 из 2.');
        $this->assertDatabaseCount('parser_runs', 2);
        foreach (['altyn.card-rules', 'altyn.card-terms'] as $key) {
            $this->assertDatabaseHas('parser_runs', ['parser_key' => $key, 'origin' => 'admin', 'status' => 'baseline']);
        }
        Http::assertSentCount(6);
    }

    #[Test]
    public function test_unavailable_rules_do_not_block_the_card_terms_or_hide_the_failure(): void
    {
        $this->fakeAltynSources(rulesStatus: 503);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');

        $this->post(self::ALTYN_CHECK)->assertRedirect(self::PAGE.'#parsers-altyn');

        $this->page(self::PAGE)->assertOk()
            ->assertSeeTextInOrder(['Успешно проверено 1 из 2.', 'С ошибками — 1.', 'Правила карты и подписок', 'HTTP 503', 'Условия виртуальной карты USD', 'Первая загрузка']);
        $this->assertDatabaseHas('parser_runs', ['parser_key' => AltynRules::KEY, 'status' => 'failed']);
        $this->assertDatabaseHas('parser_runs', ['parser_key' => 'altyn.card-terms', 'status' => 'baseline']);
        Http::assertSentCount(6);
    }

    #[Test]
    public function test_group_check_skips_a_busy_source_and_reports_it_separately(): void
    {
        $this->fakeAltynSources();
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');

        Cache::lock('parser:'.AltynRules::KEY, 60)->get(function (): void {
            $this->post(self::ALTYN_CHECK)->assertRedirect(self::PAGE.'#parsers-altyn');
        });

        $this->page(self::PAGE)->assertOk()->assertSeeText('Уже выполняются — 1.')
            ->assertSeeText('Этот парсер уже выполняет проверку.');
        $this->assertDatabaseMissing('parser_runs', ['parser_key' => AltynRules::KEY]);
        $this->assertDatabaseHas('parser_runs', ['parser_key' => 'altyn.card-terms', 'status' => 'baseline']);
        Http::assertSentCount(5);
    }

    #[Test]
    public function test_nested_parsers_keep_their_history_keys_and_service_groups(): void
    {
        $registry = app(ParserRegistry::class);
        Assert::same($registry->errors(), []);
        $groups = $registry->byService();
        $services = [
            'claude' => 'claude.subscription-pricing', 'chatgpt' => 'codex.pricing',
            'cursor' => 'cursor.pricing', 'gemini' => 'gemini.pricing', 'grok' => 'grok.pricing',
            'kimi' => 'kimi.pricing', 'muse-ai' => 'muse-ai.pricing', 'opencode' => 'opencode.pricing',
            'kling' => 'kling.pricing', 'perplexity' => 'perplexity.pricing',
            'runway' => 'runway.pricing', 'suno' => 'suno.usage-plans',
        ];
        foreach ($services as $slug => $key) {
            Assert::instanceOf($registry->find($key), CatalogParser::class);
            Assert::same($groups[$slug][$key], $registry->find($key));
        }

        Assert::instanceOf($groups['boloto']['boloto.catalog'], LocalParser::class);
        Assert::instanceOf($groups['boloto']['boloto.catalog'], MerchantParser::class);
        Assert::instanceOf($groups['lachuga']['lachuga.catalog'], MerchantParser::class);
        Assert::false($groups['lachuga']['lachuga.catalog'] instanceof LocalParser);
        Assert::instanceOf($groups['altyn']['altyn.card-rules'], AltynRules::class);
        Assert::instanceOf($groups['altyn']['altyn.card-terms'], Altyn::class);
        Assert::instanceOf($groups['kartli'][Kartli::KEY], Kartli::class);
        Assert::instanceOf($groups['pipl'][Pipl::KEY], Pipl::class);
        Assert::instanceOf($groups['zarub']['zarub.card-terms'], Zarub::class);
        Assert::instanceOf($groups['usd-rub']['cbr.usd'], CbrUsdRate::class);
        $this->assertDatabaseCount('parser_runs', 0);
        Http::assertNothingSent();
    }

    #[Test]
    public function test_discovery_works_before_the_first_run_and_links_the_service_by_slug(): void
    {
        Assert::instanceOf(app(ParserRegistry::class)->find('suno.usage-plans'), SunoUsagePlans::class);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $this->page('/admin')->assertOk()->assertSeeText('Парсеры')->assertSee(self::PAGE);
        $this->page(self::PAGE)->assertOk()->assertSeeText('Не найден в каталоге');
        Product::factory()->create(['name' => 'Музыка Suno', 'slug' => 'suno']);
        $this->page(self::PAGE)->assertOk()->assertSeeText('Тарифы Suno')
            ->assertSeeText('Музыка Suno')->assertSeeText('Ожидает проверки')
            ->assertSeeText('Проверить сейчас')->assertDontSee('type="file"', false)
            ->assertSee(SunoUsagePlans::SOURCE)->assertSee(self::CHECK);
        $this->assertDatabaseCount('parser_runs', 0);
    }

    #[Test]
    public function test_changed_data_has_a_different_timestamp_from_a_check_and_survives_a_failure(): void
    {
        Http::fakeSequence(SunoUsagePlans::SOURCE)
            ->push($this->snapshot())
            ->push($this->snapshot(11))
            ->push($this->encodeSnapshot(array_reverse($this->plans(11))))
            ->push('{')
            ->push($this->snapshot(11));
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $product = Product::factory()->create(['slug' => 'suno']);
        $plan = ProductPlan::factory()->for($product)->create(['name' => 'Pro', 'price_cents' => 999]);

        Carbon::setTestNow(Carbon::parse('2026-12-01 10:00:00', 'UTC'));
        $this->post(self::CHECK)->assertRedirect(self::PAGE.'?history=suno.usage-plans');
        $this->page(self::PAGE)->assertOk()->assertSeeText('Изменений не было');
        $this->travel(1)->hour();
        $this->post(self::CHECK)->assertRedirect();
        $this->travel(1)->hour();
        $this->post(self::CHECK)->assertRedirect();
        $this->travel(1)->hour();
        $this->post(self::CHECK)->assertRedirect();

        Assert::same(DB::table('parser_runs')->orderBy('id')->pluck('status')->all(), ['baseline', 'changed', 'unchanged', 'failed']);
        Assert::same(DB::table('parser_runs')->whereNotNull('snapshot')->count(), 2);
        Assert::string(DB::table('parser_runs')->value('snapshot'))->notContains('private raw data');
        Assert::same($plan->fresh()?->price_cents, 999);
        $this->page(self::PAGE)->assertOk()
            ->assertSeeTextInOrder(['Последняя проверка', '01.12.2026 18:00:00', 'Последняя успешная', '01.12.2026 17:00:00', 'Изменение данных', '01.12.2026 16:00:00'])
            ->assertSeeText('Некорректный JSON');
        $this->page(self::PAGE.'?history=suno.usage-plans')->assertOk()
            ->assertSeeText('suno.pro.month')->assertDontSeeText('suno.pro.year')->assertSeeText('Без изменений');
        $this->travel(1)->hour();
        $this->post(self::CHECK)->assertRedirect();
        $this->page(self::PAGE)->assertOk()->assertSeeText('Без изменений')->assertSeeText('01.12.2026 16:00:00');
        Http::assertSentCount(5);
    }

    #[Test]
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
        Http::assertSent(static fn (Request $request): bool => $request->url() === SunoUsagePlans::SOURCE
            && $request->method() === 'GET' && $request->hasHeader('Accept', 'application/json'));
        $this->assertDatabaseHas('parser_runs', ['status' => 'baseline', 'origin' => 'admin', 'record_count' => 7]);
    }

    #[Test]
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
            $entry = DB::table('parser_runs')->latest('id')->firstOrFail();
            Assert::same($entry->status, 'failed');
            Assert::string($entry->error)->contains($message);
            Assert::null($entry->snapshot);
        }
        $this->post(self::CHECK)->assertRedirect();
        Assert::same(DB::table('parser_runs')->latest('id')->value('status'), 'unchanged');
        Assert::same(DB::table('parser_runs')->whereNotNull('snapshot')->count(), 1);
    }

    #[Test]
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
        Http::assertSentCount(25);
        $this->assertDatabaseMissing('parser_runs', ['parser_key' => 'suno.usage-plans']);
        $this->assertDatabaseHas('parser_runs', ['parser_key' => 'codex.pricing', 'status' => 'baseline']);
        $this->assertDatabaseHas('parser_runs', ['parser_key' => 'claude.subscription-pricing', 'status' => 'baseline']);
    }

    private function fakeAltynSources(int $rulesStatus = 200): void
    {
        Http::fakeSequence(AltynRules::SOURCE)->pushFile(__DIR__.'/../Fixtures/altyn-rules.html', $rulesStatus);
        foreach ([
            Altyn::SOURCE => 'card',
            Altyn::REFERENCE => 'faq',
            Altyn::SECONDARY_SOURCE => 'card',
            Altyn::SECONDARY_REFERENCE => 'faq',
            Altyn::ARTICLE => 'limits',
        ] as $url => $file) {
            Http::fakeSequence($url)->pushFile(__DIR__.'/../Fixtures/altyn-'.$file.'.html');
        }
    }

    private function usdQuote(): string
    {
        return str_replace('19.12.2026', now('Europe/Moscow')->format('d.m.Y'), $this->fixture('cbr-usd.xml'));
    }

    private function fakeServicePrices(): void
    {
        Http::fakeSequence(Kartli::SOURCE)->pushFile(__DIR__.'/../Fixtures/kartli-tariffs.html');
        Http::fakeSequence(Pipl::SOURCE)->pushFile(__DIR__.'/../Fixtures/pipl-cards.html');
        Http::fakeSequence(Pipl::REFERENCE)->pushFile(__DIR__.'/../Fixtures/pipl-visa.html');
        Http::fakeSequence(Zarub::SOURCE)->pushFile(__DIR__.'/../Fixtures/zarub-tariffs.html');
        Http::fakeSequence(Zarub::REFERENCE)->pushFile(__DIR__.'/../Fixtures/zarub-virtual.html');
        Http::fakeSequence(Zarub::PHYSICAL)->pushFile(__DIR__.'/../Fixtures/zarub-physical.html');
        Http::fakeSequence(GeminiPricing::REFERENCE)->pushFile(__DIR__.'/../Fixtures/pricing-google-one.html');
        foreach (app(ParserRegistry::class)->all() as $parser) {
            if (! $parser instanceof ServicePricing) {
                continue;
            }

            $extension = $parser::ACCEPT === 'application/json' ? 'json' : 'html';
            Http::fakeSequence($parser->sourceUrl())->pushFile(__DIR__.'/../Fixtures/pricing-'.$parser->productSlug().'.'.$extension);
        }
    }

    #[Test]
    public function test_refresh_reports_service_and_card_failures_and_continues_independent_steps(): void
    {
        Exceptions::fake();
        File::partialMock()->shouldReceive('allFiles')->with(app_path('Parsers'))->andReturn([]);
        DB::connection()->beforeExecuting(static function (string $sql): void {
            foreach (['products', 'card_providers'] as $table) {
                if (str_starts_with($sql, "insert into `{$table}`")) {
                    throw new RuntimeException($table);
                }
            }
        });
        $errors = [];
        $success = app(CatalogRefresh::class)->run(static function (string $error) use (&$errors): void {
            $errors[] = $error;
        });

        Assert::false($success);
        Assert::same($errors, [
            'Не удалось подготовить каталог сервисов. Подробности в журнале приложения.',
            'Не удалось сохранить карты и курсы. Подробности в журнале приложения.',
        ]);
        $this->assertDatabaseHas('merchants', ['slug' => 'boloto']);
        Exceptions::assertReported(static fn (RuntimeException $error): bool => $error->getMessage() === 'products');
        Exceptions::assertReported(static fn (RuntimeException $error): bool => $error->getMessage() === 'card_providers');
    }

    #[Test]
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
        Http::assertSentCount(27);
        $this->assertRefreshHistory();
        $this->assertPublishedCatalog();
        Assert::true(MerchantOfferLinks::forShop('boloto')->where(['offer_key' => 'chatgpt-pro', 'match_kind' => 'direct'])->exists());
        $this->assertDatabaseCount('card_plans', 8);
        foreach (['zarub', 'zarub-apple-pay', 'zarub-physical'] as $slug) {
            $this->assertDatabaseHas('card_plans', ['slug' => $slug, 'is_published' => true]);
        }
        $this->assertDatabaseHas('exchange_rates', ['kind' => 'official', 'currency' => 'USD']);
        $this->assertDatabaseHas('exchange_rates', ['kind' => 'estimate', 'currency' => 'USD']);
        $runs = DB::table('parser_runs')->where('origin', 'schedule')->orderBy('id')->pluck('parser_key')->all();
        Assert::same(array_slice($runs, 12), ['boloto.catalog', 'lachuga.catalog', 'altyn.card-rules', 'altyn.card-terms', 'cbr.usd', Kartli::KEY, Pipl::KEY, 'zarub.card-terms']);
        $this->assertDatabaseHas('exchange_rates', ['kind' => 'estimate', 'rub_ten_thousandths' => 1_015_092]);
        $count = DB::table('plan_prices')->count();
        $this->artisan('parsers:sync')->assertSuccessful();
        $this->assertDatabaseCount('plan_prices', $count);
        $this->assertDatabaseCount('product_plans', 48);
        $this->assertDatabaseCount('plan_terms', 74);
        $this->assertDatabaseCount('sources', 22);
        Http::assertSentCount(27);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $this->page(self::PAGE.'?history=suno.usage-plans')->assertOk()->assertSeeText('По расписанию');
    }

    private function assertRefreshHistory(): void
    {
        $this->assertDatabaseHas('parser_runs', ['parser_key' => LachugaStore::KEY, 'status' => 'baseline', 'origin' => 'schedule', 'record_count' => 6]);
        $this->assertDatabaseHas('parser_runs', ['parser_key' => AltynRules::KEY, 'status' => 'baseline', 'origin' => 'schedule']);
        $this->assertDatabaseHas('parser_runs', ['parser_key' => 'cbr.usd', 'status' => 'baseline', 'origin' => 'schedule', 'catalog_sync' => null]);
        $this->assertDatabaseHas('parser_runs', ['parser_key' => 'altyn.card-terms', 'status' => 'baseline', 'origin' => 'schedule', 'catalog_sync' => null]);
        $this->assertDatabaseHas('parser_runs', ['parser_key' => 'codex.pricing', 'status' => 'baseline', 'origin' => 'schedule', 'record_count' => 6]);
        $this->assertDatabaseHas('parser_runs', ['parser_key' => 'suno.usage-plans', 'status' => 'baseline', 'origin' => 'schedule']);
        $this->assertDatabaseHas('parser_runs', ['parser_key' => 'claude.subscription-pricing', 'status' => 'baseline', 'origin' => 'schedule', 'record_count' => 4]);
        $this->assertDatabaseHas('parser_runs', ['parser_key' => 'suno.usage-plans', 'status' => 'unchanged', 'origin' => 'cli']);
    }

    private function assertPublishedCatalog(): void
    {
        $this->assertDatabaseCount('product_plans', 48);
        $this->assertDatabaseCount('plan_terms', 74);
        $this->assertDatabaseCount('sources', 22);
        Assert::same(ProductPlan::query()->where('channel', 'feed')->count(), 61);
        Assert::same(ProductPlan::query()->where('is_published', true)->count(), 74);
        $catalog = $this->withoutVite()->page('/find')->assertOk()->products()->keyBy('slug');
        Assert::count($catalog['claude']['plans'], 4);
        Assert::count($catalog['chatgpt']['plans'], 6);
        Assert::count($catalog['suno']['plans'], 7);
        Assert::same($catalog['chatgpt']['plans']->firstOrFail('name', 'Free')['amount'], '0.00');
        Assert::same($catalog['suno']['plans']->firstOrFail('name', 'Pro (год)')['amount'], '96.00');
        $this->assertDatabaseMissing('product_plans', ['slug' => 'max-5x']);
        $this->assertDatabaseMissing('product_plans', ['slug' => 'max-5x-1m']);
        Assert::array($catalog['claude']['plans']->firstWhere('name', 'Max'))->doesNotHaveKeys('referenceInvoice');
        Assert::same($catalog['suno']['plans']->firstOrFail('name', 'Pro')['regionalPrices'], ['EUR' => 900]);
        Assert::same($catalog['suno']['plans']->firstOrFail('name', 'Pro (год)')['regionalPrices'], ['EUR' => 8640]);
        $this->assertPublishedPlanPrice('claude', 'max', 10_000);
        $this->assertPublishedPlanPrice('claude', 'pro-1y', 20_000, 12);
        $this->assertPublishedPlanPrice('suno', 'pro-1y', 9600, 12);
        $this->assertPublishedPlanPrice('chatgpt', 'free', 0);
        $this->assertPublishedPlanPrice('chatgpt', 'plus', 2000);
    }
}
