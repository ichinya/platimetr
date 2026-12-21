<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Services\ServiceCatalog;
use App\Models\Product;
use App\Parsers\Merchants\LachugaStore;
use Database\Seeders\Examples\ExampleCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MerchantServicesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->seed(ExampleCatalogSeeder::class);
    }

    public function test_new_services_are_searchable_without_synthetic_plans_and_admin_edits_survive_reseeding(): void
    {
        $services = [
            'gemini' => 'гемини', 'kling' => 'клинг', 'runway' => 'ранвей',
            'grok' => 'грок', 'cursor' => 'курсор', 'perplexity' => 'перплексити',
            'opencode' => 'опенкод', 'muse-ai' => 'мьюз', 'kimi' => 'кими',
        ];
        $catalog = $this->get('/find')->assertOk()->viewData('products')->keyBy('slug');
        foreach ($services as $slug => $alias) {
            $this->assertSame('/find/'.$slug, $catalog[$slug]['path']);
            $this->assertContains($alias, explode(', ', $catalog[$slug]['aliases']));
            $this->assertCount(match ($slug) {
                'kling' => 8,
                'perplexity' => 5,
                default => 0,
            }, $catalog[$slug]['plans']);
        }
        $this->get('/')->assertOk()->assertSee(url('/find/kling'))->assertSee(url('/find/gemini'))->assertSeeText('Все сервисы');
        $this->get('/find/kling')->assertOk()->assertViewIs('plans')->assertSeeText('Ultra+');
        $this->get('/find/gemini/pro')->assertNotFound();
        Product::where('slug', 'gemini')->update(['name' => 'Google Gemini', 'is_published' => false]);
        app(ServiceCatalog::class)->initialize();
        $this->assertDatabaseCount('products', 12);
        $this->assertDatabaseHas('products', ['slug' => 'gemini', 'name' => 'Google Gemini', 'is_published' => false]);
        $this->get('/find/gemini')->assertNotFound();
        $this->get('/shops/boloto/gemini-pro')->assertOk()->assertDontSee('/find/gemini');
    }

    public function test_merchant_subscriptions_are_available_after_plan_selection_but_not_in_the_picker(): void
    {
        $html = str_replace(
            [
                'chatgpt-pro-20x', 'ChatGPT Pro 20X/200 1 месяц\",\"categoryName\":\"ChatGPT',
                'claude-max-5x-1-mesyac', 'CLAUDE MAX 5X 1 месяц\",\"categoryName\":\"Claude',
                'chatgpt-plus-na-vash-akkaunt', 'ChatGPT Plus 1 мес\",\"categoryName\":\"ChatGPT',
            ],
            [
                'kling-pro-1-mesyac', 'Kling Pro 1 месяц\",\"categoryName\":\"Kling',
                'gemini-ultra-5x-na-1-mesyac', 'Gemini Ultra 5x на 1 месяц\",\"categoryName\":\"Gemini',
                'runaway-max-1-mesyac', 'Runway MAX 1 месяц\",\"categoryName\":\"Runway',
            ],
            file_get_contents(__DIR__.'/../Fixtures/lachuga.html'),
        );
        Http::fakeSequence(LachugaStore::SOURCE)->push($html)->push(str_replace('1596000', '1620000', $html));
        $this->artisan('parsers:check', ['key' => LachugaStore::KEY])->assertSuccessful();

        $this->get('/find/kling')->assertOk()->assertViewIs('plans')
            ->assertSeeText('Официальные цены в USD')->assertSee('/find/kling/pro')
            ->assertDontSee('/shops/')->assertDontSeeText('15 960 ₽')->assertDontSeeText('Услуги посредников');
        $this->get('/find/gemini')->assertOk()->assertDontSee('/shops/')->assertDontSeeText('Gemini Ultra 5x');
        $this->get('/shops/boloto')->assertSee('/shops/boloto/gemini-pro')->assertSeeText('2 109,40 ₽');
        $this->get('/shops/lachuga')->assertSee('/shops/lachuga/gemini-ultra-5x-na-1-mesyac')
            ->assertSee('/shops/lachuga/runaway-max-1-mesyac')->assertSeeText('15 960 ₽');
        $this->get('/shops/boloto/gemini-pro')->assertOk()->assertSee(url('/find/gemini'))->assertViewHas('comparison', null);
        $this->get('/find/gemini?invoice=1')->assertOk()->assertViewIs('find')
            ->assertViewHas('service', 'gemini')->assertViewHas('selectedPlan', null);
        $this->get('/find/runway')->assertOk()->assertDontSeeText('Runway Max')->assertDontSee('/shops/');

        $this->get('/shops/lachuga/kling-pro-1-mesyac')->assertOk()->assertSee('/find/kling/pro');
        $offers = $this->get('/find/kling/pro')->assertOk()->viewData('merchants')['lachuga']['items'];
        $this->assertSame(['Pro'], array_column($offers, 'plan'));
        $this->assertSame(1596000, $offers[0]['quote']['sbp']);
        $this->artisan('parsers:check', ['key' => LachugaStore::KEY])->assertSuccessful();
        $this->assertSame(1620000, $this->get('/find/kling/pro')->viewData('merchants')['lachuga']['items'][0]['quote']['sbp']);
        $this->get('/find/kling')->assertOk()->assertDontSeeText('16 200 ₽')->assertDontSeeText('15 960 ₽');
        Http::assertSentCount(2);
    }

    public function test_services_with_only_sold_out_offers_are_skipped(): void
    {
        $this->get('/find/muse-ai')->assertOk()->assertDontSeeText('Покупка аккаунта')->assertDontSee('/find/muse-ai/account')
            ->assertDontSeeText('ACC Muse AI (1 млрд токенов)')->assertDontSeeText('Нет в наличии');
        $this->get('/find/muse-ai/account')->assertNotFound();
        $this->get('/find/muse-ai/kyc')->assertNotFound();
    }

    public function test_claude_picker_separates_official_prices_and_three_services_including_sbp_fees(): void
    {
        $this->get('/find/claude')->assertOk()->assertSeeText('$100')
            ->assertSeeTextInOrder(['Услуги посредников', 'Покупка аккаунта', 'от 413,40 ₽',
                'Прохождение KYC', 'от 3 699,40 ₽', 'Аккаунт + KYC', 'от 3 973,94 ₽'])
            ->assertSee(url('/find/claude/account'))->assertSee(url('/find/claude/kyc'))->assertSee(url('/find/claude/account-kyc'))
            ->assertDontSee('/shops/')->assertDontSeeText('Болото')->assertDontSeeText('Формат не уточнён');
        $this->get('/find/claude/account')->assertOk()->assertSeeText('Готовый аккаунт')->assertSeeText('413,40 ₽')
            ->assertDontSeeText('Готовый аккаунт с KYC')->assertDontSeeText('KYC-верификация');
        $this->get('/find/claude/account-kyc')->assertOk()->assertSeeText('Готовый аккаунт с KYC')
            ->assertSeeText('3 973,94 ₽')->assertDontSeeText('413,40 ₽')->assertDontSeeText('KYC-верификация');
        $this->get('/shops/boloto/claude-gotovyy-akkaunt-s-kyc')->assertOk()->assertSee(url('/find/claude/account-kyc'));
        $this->get('/find/claude/max')->assertOk()->assertDontSee('Готовый аккаунт')->assertDontSee('KYC-верификация');
        $this->get('/find/claude/kyc/sg')->assertNotFound();
        $this->get('/find/suno/kyc')->assertNotFound();
        Product::where('slug', 'claude')->update(['is_published' => false]);
        $this->get('/find/claude/kyc')->assertNotFound();
        $this->get('/shops/boloto/claude-kyc-verifikatsiya')->assertOk()->assertDontSee('/find/claude/kyc');
        Http::assertNothingSent();
    }

    public function test_kyc_compares_countries_and_tracks_the_lowest_available_price_across_stores(): void
    {
        $html = str_replace(
            ['Готовый Claude Max', '\"slug\":\"phone\"', '\"count\":7'],
            [
                'Готовый аккаунт Claude с подпиской Max 5x и с KYC',
                '\"slug\":\"claude-uz\",\"name\":\"Claude Верификация личности Узбекистан\",\"variants\":[{\"id\":\"uz\",\"priceCents\":604800,\"available\":true}]},'
                .'{\"topCategorySlug\":\"razovye-uslugi\",\"slug\":\"claude-rs\",\"name\":\"Claude Верификация личности Сербия\",\"variants\":[{\"id\":\"rs\",\"priceCents\":403200,\"available\":true}]',
                '\"count\":8',
            ],
            file_get_contents(__DIR__.'/../Fixtures/lachuga.html'),
        );
        Http::fakeSequence(LachugaStore::SOURCE)->push($html)->push(str_replace('403200', '355000', $html))
            ->push(str_replace('403200,\"available\":true', '355000,\"available\":false', $html));
        $this->artisan('parsers:check', ['key' => LachugaStore::KEY])->assertSuccessful();
        $this->get('/find/claude')->assertOk()->assertSeeText('от 3 699,40 ₽')
            ->assertDontSeeText('Сербия')->assertDontSeeText('Лачуга')->assertDontSeeText('20 000 ₽');
        $this->get('/find/claude/kyc')->assertOk()
            ->assertSeeTextInOrder(['Болото', '3 699,40 ₽', 'KYC · Сербия', 'Лачуга', '4 032 ₽', 'KYC · Узбекистан', '6 048 ₽'])
            ->assertSee('/shops/boloto/claude-kyc-verifikatsiya')->assertSee('/shops/lachuga/claude-rs')
            ->assertSee('/shops/lachuga/claude-uz')->assertDontSeeText('аккаунт с KYC')->assertDontSeeText('20 000 ₽');
        $this->get('/shops/lachuga/claude-rs')->assertSee(url('/find/claude/kyc'));
        $this->get('/find/claude/account-kyc')->assertDontSeeText('20 000 ₽')->assertDontSeeText('Сербия');
        $this->artisan('parsers:check', ['key' => LachugaStore::KEY])->assertSuccessful();
        $this->get('/find/claude')->assertSeeText('от 3 550 ₽')->assertDontSeeText('3 699,40 ₽');
        $this->get('/find/claude/kyc')->assertSeeTextInOrder(['Сербия', '3 550 ₽', 'Болото', 'Узбекистан']);
        $this->artisan('parsers:check', ['key' => LachugaStore::KEY])->assertSuccessful();
        $this->get('/find/claude')->assertSeeText('от 3 699,40 ₽')->assertDontSeeText('3 550 ₽');
        $this->get('/find/claude/kyc')->assertSeeTextInOrder(['Болото', 'Узбекистан'])
            ->assertDontSeeText('Сербия')->assertDontSeeText('Нет в наличии')->assertDontSee('/shops/lachuga/claude-rs');
        Http::assertSentCount(3);
    }
}
