<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ProductPlan;
use App\Parsers\Merchants\LachugaStore;
use App\Parsers\ParserRunner;
use Database\Seeders\Examples\ExampleCatalogSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laratesto\Attribute\RefreshDatabase;
use MoonShine\Laravel\Models\MoonshineUser;
use Testo\Assert;
use Testo\Test;
use Tests\TestCase;
use UnexpectedValueException;

#[RefreshDatabase]
class LachugaStoreTest extends TestCase
{
    private const string STORE = '/shops/lachuga';

    private const string CHECK = '/admin/parsers/lachuga.catalog/check';

    protected function setUpLaravel(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
    }

    private function html(): string
    {
        return $this->fixture('lachuga.html');
    }

    #[Test]
    public function test_admin_check_estimates_card_and_sbp_totals_and_preserves_store_prices(): void
    {
        $this->seed(ExampleCatalogSeeder::class);
        Http::fakeSequence(LachugaStore::SOURCE)->push($this->html());
        $this->post(self::CHECK)->assertRedirect(route('moonshine.login'));
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $this->page('/admin/page/parsers')->assertOk()->assertSeeText('Лачуга · подписки и аккаунты')
            ->assertSee(self::CHECK)->assertSee(self::STORE);
        $this->post(self::CHECK)->assertRedirect('/admin/page/parsers?history=lachuga.catalog');
        $this->assertDatabaseHas('parser_runs', ['parser_key' => LachugaStore::KEY, 'record_count' => 6, 'origin' => 'admin']);
        $store = $this->page(self::STORE)->assertOk()->assertSeeText('Витрина «Лачуги»')
            ->assertSee('href="https://lachuga.shop/?ref=2gpax88"', false)
            ->assertSeeText('Готовый аккаунт')->assertSeeText('Приглашение в команду')->assertDontSee('phone');
        $items = $this->page('/tools')->assertOk()->assertSee(self::STORE)->merchants()['lachuga']['items'];
        Assert::count(array_unique(array_column($items, 'path')), 5);
        $store->assertDontSee('href="'.self::STORE.'/claude-pro"', false)->assertDontSeeText('Нет в наличии');
        foreach ($items as $item) {
            $store->assertSee($item['path']);
            $this->page($item['path'])->assertOk()->assertViewHas('item', $item);
        }
        $this->page(self::STORE.'/chatgpt-pro')->assertOk()->assertSeeText('15 960 ₽')->assertSeeText('15 162 ₽')
            ->assertSeeText('≈ 16 747,12 ₽')->assertSeeText('+787,12 ₽')
            ->assertSeeText('На 1 585,12 ₽ дешевле')->assertSee('/find/chatgpt/pro-200')
            ->assertSee('href="https://lachuga.shop/?ref=2gpax88"', false)->assertDontSeeText('Болото');
        $this->page(self::STORE.'/chatgpt-plus')->assertSeeText('данные сессии')->assertDontSeeText('Криптовалюта');
        $this->page(self::STORE.'/claude-pro')->assertOk()->assertSeeText('Нет в наличии')
            ->assertDontSeeText('4 536 ₽')->assertDontSee('href="https://lachuga.shop/?ref=2gpax88"', false);
        $store->assertSeeText('≈ 20 986,36 ₽');
        $this->page(self::STORE.'/claude-max-account')->assertViewHas('comparison', null)
            ->assertSeeTextInOrder(['Карта или СБП', '≈ 20 986,36 ₽', '20 000 ₽', 'Комиссия за оплату', '+986,36 ₽', '19 000 ₽'])
            ->assertDontSeeText('20 833,34 ₽');
        $offerId = DB::table('merchant_offers')->where('offer_key', 'variant-3')->value('id');
        $this->assertDatabaseHas('merchant_offer_prices', ['offer_id' => $offerId, 'method' => 'base', 'amount_minor' => 2_000_000, 'closed_at' => null]);
        foreach (['sbp', 'card'] as $method) {
            $this->assertDatabaseMissing('merchant_offer_prices', ['offer_id' => $offerId, 'method' => $method, 'closed_at' => null]);
            $this->assertDatabaseHas('merchant_payment_methods', ['method' => $method, 'fee_bps' => 470, 'fee_basis' => 'total', 'is_estimate' => true, 'closed_at' => null]);
        }
        $this->page(self::STORE.'/unknown')->assertNotFound();
        $this->page('/shops/unknown')->assertNotFound();
        Http::assertSentCount(1);
    }

    #[Test]
    public function test_only_available_own_monthly_offers_match_published_plans_and_keep_store_prices_separate(): void
    {
        $this->seed(ExampleCatalogSeeder::class);
        Http::fakeSequence(LachugaStore::SOURCE)->push($this->html());
        $this->artisan('parsers:check', ['key' => LachugaStore::KEY])->assertSuccessful();
        $response = $this->page('/find/chatgpt/pro')->assertOk();
        Assert::same(array_column($response->merchants()['lachuga']['items'], 'plan'), ['Plus', 'Pro 200']);
        Assert::same(collect($response->merchants()['lachuga']['items'])->firstOrFail('plan', 'Pro 200')['quote']['sbp'], 1_674_712);
        Assert::same(collect($response->merchants()['boloto']['items'])->firstOrFail('plan', 'Pro 200')['quote']['sbp'], 1_664_200);
        $offers = $this->page('/find/claude/max')->assertOk()->merchants()['lachuga']['items'];
        Assert::same(array_column($offers, 'slug'), ['claude-max-5x']);
        $this->page('/find/suno/pro')->assertViewHas('merchants', static fn (array $merchants): bool => ! isset($merchants['lachuga']));
        ProductPlan::query()->where('name', 'Plus')->update(['is_published' => false]);
        $visible = $this->page('/find/chatgpt/pro')->assertOk()->merchants()['lachuga'];
        Assert::same(array_column($visible['items'], 'plan'), ['Pro 200']);
        $this->page(self::STORE.'/chatgpt-plus')->assertViewHas('comparison', null);
        Http::assertSentCount(1);
    }

    #[Test]
    public function test_separate_kyc_and_verified_accounts_with_subscriptions_are_excluded_from_comparison(): void
    {
        $this->seed(ExampleCatalogSeeder::class);
        $html = str_replace(
            ['Готовый Claude Max', '\"slug\":\"phone\"'],
            [
                'Готовый аккаунт Claude с подпиской Max 5x и с KYC',
                '\"slug\":\"claude-verification\",\"name\":\"Claude Верификация личности\",\"categoryName\":null,\"variants\":[{\"id\":\"verify\",\"priceCents\":403200,\"available\":true}]',
            ],
            $this->html()
        );
        Http::fakeSequence(LachugaStore::SOURCE)->push($html);
        $this->artisan('parsers:check', ['key' => LachugaStore::KEY])->assertSuccessful();
        $this->page(self::STORE.'?type=account-subscription')->assertOk()->assertSeeText('KYC включена')
            ->assertDontSeeText('Claude Верификация личности');
        $this->page(self::STORE.'/claude-max-account')->assertOk()->assertSeeText('отдельный аккаунт с активной подпиской')
            ->assertViewHas('comparison', null);
        $this->page(self::STORE.'?type=kyc')->assertOk()->assertSeeText('Claude Верификация личности')
            ->assertDontSeeText('KYC включена')->assertSeeText('≈ 4 230,85 ₽');
        $this->page(self::STORE.'/claude-verification')->assertOk()->assertSeeText('Прохождение KYC')
            ->assertDontSeeText('Срок не указан')->assertViewHas('comparison', null);
        $this->page('/find/claude/max')->assertOk()->assertDontSeeText('Claude Верификация личности')
            ->assertDontSeeText('Готовый аккаунт Claude');
    }

    #[Test]
    public function test_variants_with_the_same_slug_keep_separate_prices_and_are_not_linked_to_one_plan(): void
    {
        $this->seed(ExampleCatalogSeeder::class);
        $variant = '\"id\":\"variant-1\"';
        $second = '\"id\":\"variant-6\",\"name\":\"1 месяц\",\"durationDays\":30,\"priceCents\":1500000,\"cryptoPriceCents\":1425000,\"available\":true';
        Http::fakeSequence(LachugaStore::SOURCE)->push(str_replace($variant, $second.'},{'.$variant, $this->html()));

        $result = app(ParserRunner::class)->check(new LachugaStore, 'schedule');
        Assert::same($result['status'], 'baseline');
        $items = $this->page('/tools')->assertOk()->merchants()['lachuga']['items'];
        $prices = array_column($items, 'priceKop', 'slug');
        Assert::same($prices['claude-max-5x-variant-1'], 1_596_000);
        Assert::same($prices['claude-max-5x-variant-6'], 1_500_000);
        $this->page(self::STORE.'/claude-max-5x-variant-1')->assertOk()->assertViewHas('comparison', null);
        $this->page(self::STORE.'/claude-max-5x-variant-6')->assertOk()->assertViewHas('comparison', null);
        Http::assertSentCount(1);
    }

    #[Test]
    public function test_a_change_of_duration_or_plan_name_excludes_the_offer_from_comparison(): void
    {
        $this->seed(ExampleCatalogSeeder::class);
        $html = $this->html();
        Http::fakeSequence(LachugaStore::SOURCE)
            ->push(str_replace('ChatGPT Pro 20X/200', 'ChatGPT Plus', $html))
            ->push(str_replace('\"durationDays\":30', '\"durationDays\":90', $html));
        $runner = app(ParserRunner::class);
        $parser = new LachugaStore;
        Assert::same($runner->check($parser, 'schedule')['status'], 'baseline');
        $catalog = $this->page('/find/chatgpt/pro')->assertOk()->merchants()['lachuga'];
        Assert::same(array_column($catalog['items'], 'plan'), ['Plus']);
        Assert::same($runner->check($parser, 'schedule')['status'], 'changed');
        $this->page('/find/chatgpt/pro')->assertOk()->assertViewHas('merchants', static fn (array $merchants): bool => ! isset($merchants['lachuga']));
        $this->page(self::STORE)->assertOk()->assertSeeText('90 дн.');
    }

    #[Test]
    public function test_local_checks_are_isolated_and_incomplete_online_responses_keep_the_latest_good_snapshot(): void
    {
        $html = $this->html();
        $runner = app(ParserRunner::class);
        $parser = new LachugaStore;
        Assert::same($runner->check($parser, 'cli', $html)['status'], 'baseline');
        $this->page(self::STORE)->assertSeeText('Пока нет проверенных данных');
        $updated = str_replace(['1596000', '1516200'], ['2100000', '1995000'], $html);
        Http::fakeSequence(LachugaStore::SOURCE)->push($html)->push($updated)
            ->push($updated)->push('<html>Нет каталога</html>')->pushStatus(503);
        foreach (['baseline', 'changed', 'unchanged', 'failed', 'failed'] as $status) {
            Assert::same($runner->check($parser, 'schedule')['status'], $status);
        }
        $item = $this->page(self::STORE.'/chatgpt-pro')->assertOk()
            ->assertSeeTextInOrder(['≈ 22 035,68 ₽', '21 000 ₽', '+1 035,68 ₽', '19 950 ₽'])
            ->assertDontSeeText('15 960 ₽')->item();
        Assert::same($item['quote']['sbp'] ?? null, 2_203_568);
        Assert::same($item['quote']['card'] ?? null, 2_203_568);
        Assert::same($item['quote']['cardFee'] ?? null, 103_568);
        Assert::same(DB::table('parser_runs')->whereNotNull('source_url')->whereNotNull('snapshot')->count(), 2);
        $this->assertDatabaseCount('product_plans', 0);
    }

    #[Test]
    public function test_rejects_bad_prices_unsafe_slugs_duplicate_keys_and_incomplete_catalogs(): void
    {
        $parser = new LachugaStore;
        foreach ([
            ['1596000', '-1'], ['chatgpt-pro-20x', '../order'], ['variant-2', 'variant-0'],
            ['"count\":7', '"count\":8'], ['"unavailable\":false', '"unavailable\":true'],
        ] as [$from, $to]) {
            $html = str_replace($from, $to, $this->html());
            Assert::notSame($html, $this->html());
            try {
                $parser->parse($html);
                Assert::fail("Приняты некорректные данные {$from}");
            } catch (UnexpectedValueException $error) {
                Assert::notBlank($error->getMessage());
            }
        }
    }
}
