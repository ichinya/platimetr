<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ProductPlan;
use App\Parsers\Merchants\LachugaStore;
use App\Parsers\ParserRunner;
use Database\Seeders\Examples\ExampleCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use MoonShine\Laravel\Models\MoonshineUser;
use Tests\TestCase;
use UnexpectedValueException;

class LachugaStoreTest extends TestCase
{
    use RefreshDatabase;

    private const string STORE = '/shops/lachuga';

    private const string CHECK = '/admin/parsers/lachuga.catalog/check';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
    }

    private function html(): string
    {
        return file_get_contents(__DIR__.'/../Fixtures/lachuga.html');
    }

    public function test_admin_checks_public_store_and_links_the_two_payment_prices_without_extra_fees(): void
    {
        $this->seed(ExampleCatalogSeeder::class);
        Http::fakeSequence(LachugaStore::SOURCE)->push($this->html());
        $this->post(self::CHECK)->assertRedirectToRoute('moonshine.login');
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $this->get('/admin/page/parsers')->assertOk()->assertSeeText('Лачуга · подписки и аккаунты')
            ->assertSee(self::CHECK)->assertSee(self::STORE);
        $this->post(self::CHECK)->assertRedirect('/admin/page/parsers?history=lachuga.catalog');
        $this->assertDatabaseHas('parser_runs', ['parser_key' => LachugaStore::KEY, 'record_count' => 6, 'origin' => 'admin']);
        $store = $this->get(self::STORE)->assertOk()->assertSeeText('Витрина «Лачуги»')
            ->assertSeeText('Готовый аккаунт')->assertSeeText('Приглашение в команду')->assertDontSee('phone');
        $items = $this->get('/tools')->assertOk()->assertSee(self::STORE)->viewData('merchants')['lachuga']['items'];
        $this->assertCount(5, array_unique(array_column($items, 'path')));
        $store->assertDontSee('href="'.self::STORE.'/claude-pro"', false)->assertDontSeeText('Нет в наличии');
        foreach ($items as $item) {
            $store->assertSee($item['path']);
            $this->get($item['path'])->assertOk()->assertViewHas('item', $item);
        }
        $this->get(self::STORE.'/chatgpt-pro')->assertOk()->assertSeeText('15 960 ₽')->assertSeeText('15 162 ₽')
            ->assertSeeText('На 798 ₽ дешевле')->assertSee('/find/chatgpt/pro-200')
            ->assertSee('https://lachuga.shop/shop/chatgpt-pro-20x?variant=variant-0')->assertDontSeeText('Болото');
        $this->get(self::STORE.'/chatgpt-plus')->assertSeeText('данные сессии')->assertDontSeeText('Криптовалюта');
        $this->get(self::STORE.'/claude-pro')->assertOk()->assertSeeText('Нет в наличии')
            ->assertDontSeeText('4 536 ₽')->assertDontSeeText('Условия в «Лачуге»');
        $this->get(self::STORE.'/claude-max-account')->assertViewHas('comparison', null);
        $this->get(self::STORE.'/unknown')->assertNotFound();
        $this->get('/shops/unknown')->assertNotFound();
        Http::assertSentCount(1);
    }

    public function test_only_available_own_monthly_offers_match_published_plans_and_keep_store_prices_separate(): void
    {
        $this->seed(ExampleCatalogSeeder::class);
        Http::fakeSequence(LachugaStore::SOURCE)->push($this->html());
        $this->artisan('parsers:check', ['key' => LachugaStore::KEY])->assertSuccessful();
        $response = $this->get('/find/chatgpt/pro')->assertOk();
        $this->assertSame(['Plus', 'Pro 200'], array_column($response->viewData('merchants')['lachuga']['items'], 'plan'));
        $this->assertSame(1596000, collect($response->viewData('merchants')['lachuga']['items'])->firstWhere('plan', 'Pro 200')['quote']['sbp']);
        $this->assertSame(1664200, collect($response->viewData('merchants')['boloto']['items'])->firstWhere('plan', 'Pro 200')['quote']['sbp']);
        $offers = $this->get('/find/claude/max')->assertOk()->viewData('merchants')['lachuga']['items'];
        $this->assertSame(['claude-max-5x'], array_column($offers, 'slug'));
        $this->get('/find/suno/pro')->assertViewHas('merchants', static fn (array $merchants): bool => ! isset($merchants['lachuga']));
        ProductPlan::whereName('Plus')->update(['is_published' => false]);
        $visible = $this->get('/find/chatgpt/pro')->assertOk()->viewData('merchants')['lachuga'];
        $this->assertSame(['Pro 200'], array_column($visible['items'], 'plan'));
        $this->get(self::STORE.'/chatgpt-plus')->assertViewHas('comparison', null);
        Http::assertSentCount(1);
    }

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
        $this->get(self::STORE.'?type=account-subscription')->assertOk()->assertSeeText('KYC включена')
            ->assertDontSeeText('Claude Верификация личности');
        $this->get(self::STORE.'/claude-max-account')->assertOk()->assertSeeText('отдельный аккаунт с активной подпиской')
            ->assertViewHas('comparison', null);
        $this->get(self::STORE.'?type=kyc')->assertOk()->assertSeeText('Claude Верификация личности')
            ->assertDontSeeText('KYC включена')->assertSeeText('4 032 ₽');
        $this->get(self::STORE.'/claude-verification')->assertOk()->assertSeeText('Прохождение KYC')
            ->assertDontSeeText('Срок не указан')->assertViewHas('comparison', null);
        $this->get('/find/claude/max')->assertOk()->assertDontSeeText('Claude Верификация личности')
            ->assertDontSeeText('Готовый аккаунт Claude');
    }

    public function test_a_change_of_duration_or_plan_name_excludes_the_offer_from_comparison(): void
    {
        $this->seed(ExampleCatalogSeeder::class);
        $html = $this->html();
        Http::fakeSequence(LachugaStore::SOURCE)
            ->push(str_replace('ChatGPT Pro 20X/200', 'ChatGPT Plus', $html))
            ->push(str_replace('\"durationDays\":30', '\"durationDays\":90', $html));
        $runner = app(ParserRunner::class);
        $parser = new LachugaStore;
        $this->assertSame('baseline', $runner->check($parser, 'schedule')['status']);
        $catalog = $this->get('/find/chatgpt/pro')->assertOk()->viewData('merchants')['lachuga'];
        $this->assertSame(['Plus'], array_column($catalog['items'], 'plan'));
        $this->assertSame('changed', $runner->check($parser, 'schedule')['status']);
        $this->get('/find/chatgpt/pro')->assertOk()->assertViewHas('merchants', static fn (array $merchants): bool => ! isset($merchants['lachuga']));
        $this->get(self::STORE)->assertOk()->assertSeeText('90 дн.');
    }

    public function test_local_checks_are_isolated_and_incomplete_online_responses_keep_the_latest_good_snapshot(): void
    {
        $html = $this->html();
        $runner = app(ParserRunner::class);
        $parser = new LachugaStore;
        $this->assertSame('baseline', $runner->check($parser, 'cli', $html)['status']);
        $this->get(self::STORE)->assertSeeText('Пока нет проверенных данных');
        Http::fakeSequence(LachugaStore::SOURCE)->push($html)->push(str_replace('1596000', '1620000', $html))
            ->push(str_replace('1596000', '1620000', $html))->push('<html>Нет каталога</html>')->pushStatus(503);
        foreach (['baseline', 'changed', 'unchanged', 'failed', 'failed'] as $status) {
            $this->assertSame($status, $runner->check($parser, 'schedule')['status']);
        }
        $this->get(self::STORE.'/chatgpt-pro')->assertOk()->assertSeeText('16 200 ₽')->assertDontSeeText('15 960 ₽');
        $this->assertSame(2, DB::table('parser_runs')->whereNotNull('source_url')->whereNotNull('snapshot')->count());
        $this->assertDatabaseCount('product_plans', 0);
    }

    public function test_rejects_bad_prices_unsafe_slugs_duplicate_keys_and_incomplete_catalogs(): void
    {
        $parser = new LachugaStore;
        foreach ([
            ['1596000', '-1'], ['chatgpt-pro-20x', '../order'], ['variant-2', 'variant-0'],
            ['"count\":7', '"count\":8'], ['"unavailable\":false', '"unavailable\":true'],
        ] as [$from, $to]) {
            $html = str_replace($from, $to, $this->html());
            $this->assertNotSame($this->html(), $html);
            try {
                $parser->parse($html);
                $this->fail("Приняты некорректные данные {$from}");
            } catch (UnexpectedValueException $error) {
                $this->assertNotEmpty($error->getMessage());
            }
        }
    }
}
