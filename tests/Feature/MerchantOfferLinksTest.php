<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Merchants\MerchantOfferLinks;
use App\Models\Product;
use App\Models\ProductPlan;
use App\Parsers\Merchants\BolotoStore;
use App\Parsers\Merchants\LachugaStore;
use App\Parsers\ParserRunner;
use App\Parsers\Services\KimiPricing;
use Database\Seeders\Examples\ExampleCatalogSeeder;
use Database\Seeders\MerchantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use MoonShine\Laravel\Models\MoonshineUser;
use Tests\TestCase;

class MerchantOfferLinksTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->seed(ExampleCatalogSeeder::class);
    }

    public function test_offers_reference_products_and_plans_by_id_and_only_expose_published_links(): void
    {
        $plan = ProductPlan::where('slug', 'pro-200')->firstOrFail();
        $this->assertTrue(MerchantOfferLinks::forShop('boloto')->where(['offer_key' => 'chatgpt-pro', 'product_id' => $plan->product_id, 'plan_id' => $plan->plan_id])->exists());
        $plan->update(['name' => 'Pro 20×']);
        $this->seed(MerchantSeeder::class);
        $this->assertSame(41, MerchantOfferLinks::forShop('boloto')->count());
        $this->get('/shops/boloto/chatgpt-pro')->assertOk()->assertSeeText('Pro 20×')->assertSee('/find/chatgpt/pro-200');
        $offers = $this->get('/find/chatgpt/pro-200')->viewData('merchants')['boloto'];
        $this->assertSame($plan->id, collect($offers['items'])->firstWhere('slug', 'chatgpt-pro')['planId']);
        $plan->update(['is_published' => false]);
        $this->get('/shops/boloto/chatgpt-pro')->assertOk()->assertSee('/find/chatgpt')
            ->assertDontSee('/find/chatgpt/pro-200')->assertViewHas('comparison', null);
        $plan->product->update(['is_published' => false]);
        $this->get('/shops/boloto/chatgpt-pro')->assertDontSee('/find/chatgpt');
        Http::assertNothingSent();
    }

    public function test_services_and_trials_are_never_ranked_as_standard_subscriptions(): void
    {
        $claude = Product::where('slug', 'claude')->firstOrFail();
        foreach (['claude-kyc-verifikatsiya', 'claude-gotovyy-akkaunt', 'claude-gotovyy-akkaunt-s-kyc'] as $key) {
            $this->assertTrue(MerchantOfferLinks::forShop('boloto')->where(['offer_key' => $key, 'product_id' => $claude->id, 'plan_id' => null])->exists());
        }
        $page = $this->get('/find/perplexity/pro')->assertOk();
        $this->assertSame(['perplexity-pro'], array_column($page->viewData('merchants')['boloto']['items'], 'slug'));
        $this->assertSame('Perplexity Pro Trial', $page->viewData('related')[$page->viewData('selectedPlan')][0]['title']);
        $this->get('/shops/boloto/perplexity-pro-trial')->assertSee('/find/perplexity/pro')
            ->assertViewHas('comparison', null);
        $this->get('/find/perplexity')->assertDontSeeText('Perplexity Pro Trial');
    }

    public function test_successful_import_replaces_links_and_failed_or_preview_import_keeps_them(): void
    {
        $parser = new BolotoStore;
        $runner = app(ParserRunner::class);
        $snapshot = str_replace('Suno Pro •', 'Suno Pro 3 мес •', $parser->editableSnapshot());
        $runner->check($parser, 'cli', $snapshot);
        $runner->check($parser, 'admin', '{}');
        $this->assertTrue(MerchantOfferLinks::forShop('boloto')->where(['offer_key' => 'suno-pro'])->exists());
        $this->assertSame('baseline', $runner->check($parser, 'admin', $snapshot)['status']);
        $this->assertFalse(MerchantOfferLinks::forShop('boloto')->where(['offer_key' => 'suno-pro'])->exists());
        $page = $this->get('/find/suno/pro')->assertOk();
        $pro = $page->viewData('selectedPlan');
        $this->assertTrue(MerchantOfferLinks::forShop('boloto')->where(['offer_key' => 'suno-pro-3-mes', 'plan_id' => ProductPlan::findOrFail($pro)->plan_id])->exists());
        $this->assertSame(3, $page->viewData('merchants')['boloto']['renewals'][$pro][0]['months']);
        $this->assertNotContains($pro, array_column($page->viewData('merchants')['boloto']['items'], 'planId'));
    }

    public function test_an_account_bundle_links_to_both_services_without_joining_either_price_ranking(): void
    {
        $plans = [];
        foreach (['cursor', 'grok'] as $service) {
            $plans[] = ProductPlan::factory()->for(Product::where('slug', $service)->firstOrFail())
                ->create(['name' => 'Super', 'period' => 'месяц', 'is_published' => true]);
        }
        $html = str_replace(
            'Готовый Claude Max\",\"categoryName\":\"Claude',
            'Cursor Super + Grok Super 1 месяц\",\"categoryName\":\"Cursor',
            file_get_contents(__DIR__.'/../Fixtures/lachuga.html'),
        );
        Http::fakeSequence(LachugaStore::SOURCE)->push($html)->push($html)->pushStatus(503);
        $runner = app(ParserRunner::class);
        foreach (['baseline', 'unchanged', 'failed'] as $status) {
            $this->assertSame($status, $runner->check(new LachugaStore, 'schedule')['status']);
        }
        $this->assertSame(2, MerchantOfferLinks::forShop('lachuga')->where('offer_key', 'variant-3')->count());
        $detail = $this->get('/shops/lachuga/claude-max-account')->assertOk()->assertViewHas('comparison', null);
        foreach ($plans as $plan) {
            $url = '/find/'.$plan->product->slug.'/super';
            $detail->assertSee($url);
            $page = $this->get($url)->assertOk()->assertViewHas('merchants', static fn (array $merchants): bool => ! isset($merchants['lachuga']));
            $this->assertSame('Cursor Super + Grok Super 1 месяц', $page->viewData('related')[$plan->id][0]['title']);
        }
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $this->get('/admin/page/parsers')->assertOk()->assertSeeText('Связи с каталогом')
            ->assertSeeTextInOrder(['Gemini Pro 3 мес', 'Нет в наличии'])
            ->assertSee('/find/grok/super')->assertSee('/find/cursor/super');
        Http::assertSentCount(3);
    }

    public function test_kimi_reconciles_merchant_names_and_keeps_legacy_accounts_out_of_the_direct_price_ranking(): void
    {
        $html = str_replace(
            'Готовый Claude Max\",\"categoryName\":\"Claude',
            'Kimi ALLEGRETTO / Pro 1 месяц. Готовый аккаунт\",\"categoryName\":\"Kimi',
            file_get_contents(__DIR__.'/../Fixtures/lachuga.html'),
        );
        Http::fakeSequence(KimiPricing::SOURCE)->push(file_get_contents(__DIR__.'/../Fixtures/pricing-kimi.json'));
        Http::fakeSequence(LachugaStore::SOURCE)->push($html)->push(str_replace('ALLEGRETTO / Pro', 'MODERATO / Pro', $html));
        $this->assertFalse(app(ParserRunner::class)->check(new KimiPricing, 'schedule')['sync']['error']);
        $this->artisan('parsers:check', ['key' => LachugaStore::KEY])->assertSuccessful();
        $parser = new BolotoStore;
        $snapshot = str_replace(['Kimi Plus •', 'Kimi Max •'], ['Kimi Moderato •', 'Kimi ALLEGRO 1 месяц. Готовый аккаунт •'], $parser->editableSnapshot());
        $this->assertSame('baseline', app(ParserRunner::class)->check($parser, 'admin', $snapshot)['status']);

        $this->get('/shops/boloto/kimi-moderato')->assertOk()->assertSee('/find/kimi/plus')->assertSeeText('Plus (MODERATO)');
        $page = $this->get('/find/kimi/max')->assertOk();
        $account = $page->viewData('related')[$page->viewData('selectedPlan')][0];
        $this->assertSame('Готовый аккаунт с подпиской', $account['format']);
        $this->assertSame('Kimi ALLEGRO 1 месяц. Готовый аккаунт', $account['title']);
        $page = $this->get('/find/kimi/pro')->assertOk()->assertViewHas('merchants', static fn (array $merchants): bool => ! isset($merchants['lachuga']));
        $this->assertSame('Kimi ALLEGRETTO / Pro 1 месяц. Готовый аккаунт', $page->viewData('related')[$page->viewData('selectedPlan')][0]['title']);
        $this->get('/shops/boloto/kimi-pro')->assertOk()->assertSee('/find/kimi/pro');

        $this->artisan('parsers:check', ['key' => LachugaStore::KEY])->assertSuccessful();
        $this->get('/shops/lachuga/claude-max-account')->assertOk()->assertSee('/find/kimi')->assertDontSee('/find/kimi/');
        Http::assertSentCount(3);
    }

    public function test_account_with_a_specific_claude_subscription_links_to_max_only(): void
    {
        $html = str_replace('Готовый Claude Max', 'Аккаунт Claude с подпиской Max 5x', file_get_contents(__DIR__.'/../Fixtures/lachuga.html'));
        Http::fakeSequence(LachugaStore::SOURCE)->push($html);
        $this->artisan('parsers:check', ['key' => LachugaStore::KEY])->assertSuccessful();
        $this->get('/shops/lachuga/claude-max-account')->assertOk()->assertSee('/find/claude/max')->assertViewHas('comparison', null);
        $page = $this->get('/find/claude/max')->assertOk();
        $this->assertSame(['Аккаунт Claude с подпиской Max 5x'], array_column($page->viewData('related')[$page->viewData('selectedPlan')], 'title'));
        $this->assertSame(['claude-max-5x'], array_column($page->viewData('merchants')['lachuga']['items'], 'slug'));
        $this->get('/find/claude/account-kyc')->assertDontSeeText('Аккаунт Claude с подпиской Max 5x');
    }
}
