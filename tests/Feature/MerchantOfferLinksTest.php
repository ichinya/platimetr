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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laratesto\Attribute\RefreshDatabase;
use MoonShine\Laravel\Models\MoonshineUser;
use Testo\Assert;
use Testo\Test;
use Tests\TestCase;

#[RefreshDatabase]
class MerchantOfferLinksTest extends TestCase
{
    protected function setUpLaravel(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->seed(ExampleCatalogSeeder::class);
    }

    #[Test]
    public function test_offers_reference_products_and_plans_by_id_and_only_expose_published_links(): void
    {
        $plan = ProductPlan::query()->where('slug', 'pro-200')->firstOrFail();
        Assert::true(MerchantOfferLinks::forShop('boloto')->where(['offer_key' => 'chatgpt-pro', 'product_id' => $plan->product_id, 'plan_id' => $plan->plan_id])->exists());
        $plan->update(['name' => 'Pro 20×']);
        $this->seed(MerchantSeeder::class);
        Assert::same(MerchantOfferLinks::forShop('boloto')->count(), 41);
        $this->page('/shops/boloto/chatgpt-pro')->assertOk()->assertSeeText('Pro 20×')->assertSee('/find/chatgpt/pro-200');
        $offers = $this->page('/find/chatgpt/pro-200')->merchants()['boloto'];
        Assert::same(collect($offers['items'])->firstOrFail('slug', 'chatgpt-pro')['planId'], $plan->id);
        $plan->update(['is_published' => false]);
        $this->page('/shops/boloto/chatgpt-pro')->assertOk()->assertSee('/find/chatgpt')
            ->assertDontSee('/find/chatgpt/pro-200')->assertViewHas('comparison', null);
        $plan->product->update(['is_published' => false]);
        $this->page('/shops/boloto/chatgpt-pro')->assertDontSee('/find/chatgpt');
        Http::assertNothingSent();
    }

    #[Test]
    public function test_disabling_the_group_hides_all_its_terms_and_links(): void
    {
        $plan = ProductPlan::query()->where('slug', 'pro-200')->firstOrFail();
        DB::table('product_plans')->where('id', $plan->plan_id)->update(['is_published' => false]);

        $this->page('/find/chatgpt/pro-200')->assertNotFound();
        $this->page('/shops/boloto/chatgpt-pro')->assertOk()->assertViewHas('comparison', null);
        Assert::true($plan->refresh()->is_published);
    }

    #[Test]
    public function test_services_and_trials_are_never_ranked_as_standard_subscriptions(): void
    {
        $claude = Product::query()->where('slug', 'claude')->firstOrFail();
        foreach (['claude-kyc-verifikatsiya', 'claude-gotovyy-akkaunt', 'claude-gotovyy-akkaunt-s-kyc'] as $key) {
            Assert::true(MerchantOfferLinks::forShop('boloto')->where(['offer_key' => $key, 'product_id' => $claude->id, 'plan_id' => null])->exists());
        }
        $page = $this->page('/find/perplexity/pro')->assertOk();
        Assert::same(array_column($page->merchants()['boloto']['items'], 'slug'), ['perplexity-pro']);
        Assert::same($page->related()[$page->selectedPlan()][0]['title'], 'Perplexity Pro Trial');
        $this->page('/shops/boloto/perplexity-pro-trial')->assertSee('/find/perplexity/pro')
            ->assertViewHas('comparison', null);
        $this->page('/find/perplexity')->assertDontSeeText('Perplexity Pro Trial');
    }

    #[Test]
    public function test_successful_import_replaces_links_and_failed_or_preview_import_keeps_them(): void
    {
        $parser = new BolotoStore;
        $runner = app(ParserRunner::class);
        $snapshot = str_replace('Suno Pro •', 'Suno Pro 3 мес •', $parser->editableSnapshot());
        $runner->check($parser, 'cli', $snapshot);
        $runner->check($parser, 'admin', '{}');
        Assert::true(MerchantOfferLinks::forShop('boloto')->where(['offer_key' => 'suno-pro'])->exists());
        Assert::same($runner->check($parser, 'admin', $snapshot)['status'], 'baseline');
        Assert::false(MerchantOfferLinks::forShop('boloto')->where(['offer_key' => 'suno-pro'])->exists());
        $page = $this->page('/find/suno/pro')->assertOk();
        $pro = $page->selectedPlan();
        Assert::true(MerchantOfferLinks::forShop('boloto')->where(['offer_key' => 'suno-pro-3-mes', 'plan_id' => ProductPlan::findOrFail($pro)->plan_id])->exists());
        Assert::same($page->merchants()['boloto']['renewals'][$pro][0]['months'], 3);
        Assert::iterable(array_column($page->merchants()['boloto']['items'], 'planId'))->notContains($pro);
    }

    #[Test]
    public function test_an_account_bundle_links_to_both_services_without_joining_either_price_ranking(): void
    {
        $plans = [];
        foreach (['cursor', 'grok'] as $service) {
            $plans[] = ProductPlan::factory()->for(Product::query()->where('slug', $service)->firstOrFail())
                ->create(['name' => 'Super', 'period' => 'месяц', 'is_published' => true]);
        }
        $html = str_replace(
            'Готовый Claude Max\",\"categoryName\":\"Claude',
            'Cursor Super + Grok Super 1 месяц\",\"categoryName\":\"Cursor',
            $this->fixture('lachuga.html'),
        );
        Http::fakeSequence(LachugaStore::SOURCE)->push($html)->push($html)->pushStatus(503);
        $runner = app(ParserRunner::class);
        foreach (['baseline', 'unchanged', 'failed'] as $status) {
            Assert::same($runner->check(new LachugaStore, 'schedule')['status'], $status);
        }
        Assert::same(MerchantOfferLinks::forShop('lachuga')->where('offer_key', 'variant-3')->count(), 2);
        $detail = $this->page('/shops/lachuga/claude-max-account')->assertOk()->assertViewHas('comparison', null);
        foreach ($plans as $plan) {
            $url = '/find/'.$plan->product->slug.'/super';
            $detail->assertSee($url);
            $page = $this->page($url)->assertOk()->assertViewHas('merchants', static fn (array $merchants): bool => ! isset($merchants['lachuga']));
            Assert::same($page->related()[$plan->id][0]['title'], 'Cursor Super + Grok Super 1 месяц');
        }
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $this->page('/admin/page/parsers')->assertOk()->assertSeeText('Связи с каталогом')
            ->assertSeeTextInOrder(['Gemini Pro 3 мес', 'Нет в наличии'])
            ->assertSee('/find/grok/super')->assertSee('/find/cursor/super');
        Http::assertSentCount(3);
    }

    #[Test]
    public function test_kimi_reconciles_merchant_names_and_keeps_legacy_accounts_out_of_the_direct_price_ranking(): void
    {
        $html = str_replace(
            'Готовый Claude Max\",\"categoryName\":\"Claude',
            'Kimi ALLEGRETTO / Pro 1 месяц. Готовый аккаунт\",\"categoryName\":\"Kimi',
            $this->fixture('lachuga.html'),
        );
        Http::fakeSequence(KimiPricing::SOURCE)->push($this->fixture('pricing-kimi.json'));
        Http::fakeSequence(LachugaStore::SOURCE)->push($html)->push(str_replace('ALLEGRETTO / Pro', 'MODERATO / Pro', $html));
        Assert::false(app(ParserRunner::class)->check(new KimiPricing, 'schedule')['sync']['error'] ?? null);
        $this->artisan('parsers:check', ['key' => LachugaStore::KEY])->assertSuccessful();
        $parser = new BolotoStore;
        $snapshot = str_replace(['Kimi Plus •', 'Kimi Max •'], ['Kimi Moderato •', 'Kimi ALLEGRO 1 месяц. Готовый аккаунт •'], $parser->editableSnapshot());
        Assert::same(app(ParserRunner::class)->check($parser, 'admin', $snapshot)['status'], 'baseline');

        $this->page('/shops/boloto/kimi-moderato')->assertOk()->assertSee('/find/kimi/plus')->assertSeeText('Plus (MODERATO)');
        $page = $this->page('/find/kimi/max')->assertOk();
        $account = $page->related()[$page->selectedPlan()][0];
        Assert::same($account['format'], 'Готовый аккаунт с подпиской');
        Assert::same($account['title'], 'Kimi ALLEGRO 1 месяц. Готовый аккаунт');
        $page = $this->page('/find/kimi/pro')->assertOk()->assertViewHas('merchants', static fn (array $merchants): bool => ! isset($merchants['lachuga']));
        Assert::same($page->related()[$page->selectedPlan()][0]['title'], 'Kimi ALLEGRETTO / Pro 1 месяц. Готовый аккаунт');
        $this->page('/shops/boloto/kimi-pro')->assertOk()->assertSee('/find/kimi/pro');

        $this->artisan('parsers:check', ['key' => LachugaStore::KEY])->assertSuccessful();
        $this->page('/shops/lachuga/claude-max-account')->assertOk()->assertSee('/find/kimi')->assertDontSee('/find/kimi/');
        Http::assertSentCount(3);
    }

    #[Test]
    public function test_account_with_a_specific_claude_subscription_links_to_max_only(): void
    {
        $html = str_replace('Готовый Claude Max', 'Аккаунт Claude с подпиской Max 5x', $this->fixture('lachuga.html'));
        Http::fakeSequence(LachugaStore::SOURCE)->push($html);
        $this->artisan('parsers:check', ['key' => LachugaStore::KEY])->assertSuccessful();
        $this->page('/shops/lachuga/claude-max-account')->assertOk()->assertSee('/find/claude/max')->assertViewHas('comparison', null);
        $page = $this->page('/find/claude/max')->assertOk();
        Assert::same(array_column($page->related()[$page->selectedPlan()], 'title'), ['Аккаунт Claude с подпиской Max 5x']);
        Assert::same(array_column($page->merchants()['lachuga']['items'], 'slug'), ['claude-max-5x']);
        $this->page('/find/claude/account-kyc')->assertDontSeeText('Аккаунт Claude с подпиской Max 5x');
    }
}
