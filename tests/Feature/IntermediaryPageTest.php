<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Merchants\MerchantCatalog;
use App\Domains\Merchants\MerchantSynchronizer;
use App\Domains\Merchants\OfferVisibility;
use App\Domains\Merchants\Providers\Boloto;
use App\Models\ProductPlan;
use App\Parsers\Merchants\BolotoStore;
use App\Parsers\ParserRunner;
use Database\Seeders\Examples\ExampleCatalogSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laratesto\Attribute\RefreshDatabase;
use Testo\Assert;
use Testo\Expect;
use Testo\Test;
use Tests\TestCase;
use UnexpectedValueException;

#[RefreshDatabase]
class IntermediaryPageTest extends TestCase
{
    private const string STORE = '/shops/boloto';

    private const string PRO = self::STORE.'/chatgpt-pro';

    protected function setUpLaravel(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        Http::fake();
    }

    #[Test]
    public function test_unpublished_shop_is_hidden_even_after_a_new_sync(): void
    {
        $sync = app(MerchantSynchronizer::class);
        $sync->sync('boloto');
        DB::table('merchants')->where('slug', 'boloto')->update(['is_published' => false]);
        $sync->sync('boloto');
        $this->page(self::STORE)->assertNotFound();
        $this->page(self::PRO)->assertNotFound();
        Assert::false(isset($this->page('/tools')->assertOk()->merchants()['boloto']));
    }

    #[Test]
    public function test_only_available_offers_are_listed_and_sold_out_bookmarks_still_open(): void
    {
        $this->page('/shops')->assertOk()->assertSee('data-page="shops"', false)
            ->assertSee('href="/shops/boloto"', false)->assertSeeText('Витрина «Болота»');
        $store = $this->page(self::STORE)->assertOk()->assertSeeText('Витрина «Болота»')
            ->assertSee('href="https://t.me/BolotoAI?start=r_402650940"', false);
        $items = app(MerchantCatalog::class)->get(app(Boloto::class), OfferVisibility::AllPublished)['items'] ?? [];
        Assert::count(array_unique(array_column($items, 'path')), 41);
        Assert::same($this->page('/tools')->assertOk()->merchants()['boloto']['items'], array_values(array_filter($items, static fn (array $item): bool => $item['stock'] > 0)));
        $store->assertDontSeeText('Muse AI')->assertDontSeeText('Нет в наличии');
        foreach ($items as $item) {
            Assert::string($item['path'])->matchesRegex('~^/shops/boloto/[a-z0-9]+(?:-[a-z0-9]+)*$~D');
            $page = $this->page($item['path'])->assertOk()->assertSeeText($item['title']);
            Assert::same($page->item(), $item);
            if ($item['stock'] === 0) {
                $store->assertDontSee('href="'.$item['path'].'"', false);
                $page->assertSeeText('Нет в наличии')->assertDontSeeText('Цена витрины')->assertDontSee('t.me/');
                Assert::null($item['quote']);

                continue;
            }

            $store->assertSee('href="'.$item['path'].'"', false);
        }
        $this->page(self::STORE.'/unknown')->assertNotFound();
        $this->page('/shops/other/chatgpt-pro')->assertNotFound();
        Http::assertNothingSent();
    }

    #[Test]
    public function test_chatgpt_pro_opens_the_paid_variant_and_compares_only_to_a_published_plan(): void
    {
        $this->seed(ExampleCatalogSeeder::class);
        $page = $this->page(self::PRO)->assertOk()
            ->assertSeeText('ChatGPT Pro 200/X20')->assertSeeText('на вашем аккаунте')
            ->assertSeeText('21.12.2026')->assertSeeText('В наличии 4 шт.')
            ->assertSeeText('15 700 ₽')->assertSeeText('Комиссия 6% +942 ₽')->assertSeeText('16 642 ₽')
            ->assertSeeText('По чеку')->assertSeeText('≈ 16 799 ₽')->assertSeeText('≈ 15 229 ₽')
            ->assertSee('/find/chatgpt/pro-200')->assertSee('href="https://t.me/BolotoAI?start=r_402650940"', false)
            ->assertDontSee('https://t.me/BolotoStore_bot');
        $item = $page->item();
        Assert::same($item['path'], self::PRO);
        Assert::same(collect($this->page('/find/chatgpt/pro')->merchants()['boloto']['items'])->firstWhere('plan', 'Pro 200'), $item);
        foreach ([100 => 10, 500 => 50] as $amount => $multiplier) {
            $page->assertSee(self::PRO.'-'.$amount);
            $this->page(self::PRO.'-'.$amount)->assertOk()->assertSeeText("ChatGPT Pro {$amount}/X{$multiplier}")
                ->assertDontSeeText('По чеку')->assertDontSeeText('на вашем аккаунте');
        }
        ProductPlan::query()->where('slug', 'pro-200')->update(['is_published' => false]);
        $this->page(self::PRO)->assertOk()->assertViewHas('comparison', null);
    }

    #[Test]
    public function test_checkout_and_estimates_come_from_the_same_snapshot(): void
    {
        $parser = new BolotoStore;
        $buttons = str_replace('1990 ₽ • нет в наличии', '1990 ₽ • 1 шт', $parser->editableSnapshot());
        Assert::same(app(ParserRunner::class)->check($parser, 'admin', $buttons)['status'], 'baseline');
        $gemini = $this->page(self::STORE.'/gemini-pro')->assertOk()
            ->assertSeeText('2 109,40 ₽')->assertSeeText('2 129,30 ₽')->assertSeeText('По счёту')->item();
        Assert::true($gemini['own']);
        Assert::same(collect($gemini['quote'])->sortKeys()->all(), [
            'card' => 212_930, 'cardFee' => 13_930, 'checkout' => true, 'crypto' => 193_030,
            'receipt' => false, 'sbp' => 210_940, 'sbpFee' => 11_940,
        ]);
        $this->page(self::STORE.'/suno-pro')->assertOk()
            ->assertSeeText('≈ 1 325 ₽')->assertSeeText('≈ 1 337,50 ₽')->assertDontSeeText('на вашем аккаунте');
    }

    #[Test]
    public function test_gemini_pro_only_offers_available_terms_even_for_a_sold_out_bookmark(): void
    {
        $this->page(self::STORE)->assertOk()->assertDontSee('gemini-pro')->assertDontSeeText('Gemini Pro');
        $month = $this->page(self::STORE.'/gemini-pro')->assertOk()->assertSeeText('Нет в наличии')
            ->assertSeeText('Последняя цена до комиссии — 1 990 ₽')->assertDontSee('data-packages')
            ->assertDontSeeText('CDK-код')->assertDontSeeText('2 109,40 ₽')->assertDontSee('t.me/');
        Assert::blank($month->terms());

        $page = $this->page(self::STORE.'/gemini-pro-3-mes?months=12')->assertOk()
            ->assertSee('<h1>Gemini Pro 3 мес в «Болоте»</h1>', false)->assertDontSee('data-packages')
            ->assertSeeText('Нет в наличии')->assertSeeText('Последняя цена до комиссии — 399 ₽')
            ->assertSeeText('CDK-код')->assertSeeText('2FA')->assertSeeText('только на активацию')
            ->assertDontSeeText('Сколько к оплате')->assertDontSee('t.me/');
        Assert::null($page->item()['quote']);
        Assert::blank($page->terms());
        Assert::blank($this->page(self::STORE.'/gemini-plus-6-mes')->terms());
    }

    #[Test]
    public function test_a_sold_out_code_keeps_its_price_without_an_active_quote_until_restocked(): void
    {
        $store = app(BolotoStore::class);
        $runner = app(ParserRunner::class);
        $buttons = $store->editableSnapshot();
        $label = 'Gemini Pro 3 мес • 399 ₽ • нет в наличии';
        Assert::string($buttons)->contains($label);
        Assert::same($runner->check($store, 'admin', $buttons)['status'], 'baseline');
        $path = self::STORE.'/gemini-pro-3-mes';
        $this->page($path)->assertOk()->assertSeeText('Нет в наличии')->assertSeeText('399 ₽');
        Assert::false(MerchantCatalog::availableOffers()->where('slug', 'gemini-pro-3-mes')->exists());
        $this->assertDatabaseMissing('merchant_offer_prices', ['amount_minor' => 39_900, 'closed_at' => null]);

        $restocked = str_replace($label, 'Gemini Pro 3 мес • 420 ₽ • 2 шт', $store->editableSnapshot());
        Assert::same($runner->check($store, 'admin', $restocked)['status'], 'changed');
        $this->page($path)->assertOk()->assertSeeText('В наличии 2 шт.')->assertSeeText('CDK-код')
            ->assertSeeText('445,20 ₽')->assertDontSeeText('Последняя цена');
        Assert::same($this->page($path)->terms()->pluck('months')->all(), [3]);
        $this->page(self::STORE.'/gemini-pro')->assertDontSee('data-packages')->assertDontSeeText('445,20 ₽');
        Assert::same($runner->check($store, 'admin', $buttons)['status'], 'changed');
        $this->assertDatabaseMissing('merchant_offer_prices', ['amount_minor' => 42_000, 'closed_at' => null]);
        $this->page(self::STORE)->assertDontSee('gemini-pro-3-mes');
    }

    #[Test]
    public function test_imported_terms_keep_the_plan_and_calculate_fees_for_each_purchase(): void
    {
        $parser = new BolotoStore;
        /** @var array<string,list<string>> $buttons */
        $buttons = json_decode($parser->editableSnapshot(), true, flags: JSON_THROW_ON_ERROR);
        $buttons['Gemini'] = [
            'Gemini Pro • 1990 ₽ • 1 шт',
            'Gemini Pro 3 мес • 5000 ₽ • 2 шт',
            'Gemini Pro на 7 месяцев • 11500 ₽ • 1 шт',
            'Gemini Pro год • нет в наличии',
            'Gemini Pro 1,5 года • нет в наличии',
            'Gemini Pro 2 года • нет в наличии',
            'Gemini Plus 6 мес • 6000 ₽ • 1 шт',
            'Аккаунт с подпиской Gemini Pro 3 мес • 2000 ₽ • 1 шт',
        ];
        $result = app(ParserRunner::class)->check($parser, 'admin', json_encode($buttons, JSON_THROW_ON_ERROR));
        Assert::same($result['status'], 'baseline');
        $terms = $this->page(self::STORE.'/gemini-pro')->assertOk()->terms();
        Assert::same($terms->pluck('months')->all(), [1, 3, 7]);
        $allTerms = collect(app(Boloto::class)->snapshot()['items'])->where('service', 'gemini')->where('plan', 'Pro');
        Assert::same($allTerms->pluck('terms.months')->sort()->values()->all(), [1, 3, 7, 12, 18, 24]);
        $quarter = $terms[1];
        Assert::same($quarter['quote']['sbp'], 530_000);
        Assert::same($quarter['quote']['card'], 535_000);
        Assert::same($quarter['quote']['crypto'], 485_000);
        Assert::false($quarter['quote']['checkout']);
        Assert::false($quarter['monthly']);
        $this->page(self::STORE)->assertOk()->assertSeeText('≈ 1 766,67 ₽/мес.');
        Http::assertNothingSent();
    }

    #[Test]
    public function test_admin_price_and_stock_changes_keep_the_link_and_do_not_reuse_the_old_receipt(): void
    {
        $parser = new BolotoStore;
        $buttons = str_replace(['15700 ₽', '1250 ₽'], ['16000 ₽', '1250,25 ₽'], $parser->editableSnapshot());
        $runner = app(ParserRunner::class);
        Assert::same($runner->check($parser, 'admin', $buttons)['status'], 'baseline');
        $this->page(self::PRO)->assertOk()->assertSeeText('≈ 16 960 ₽')->assertDontSeeText('По чеку')->assertDontSeeText('16 642 ₽');
        $this->page(self::STORE.'/suno-pro')->assertOk()->assertSeeText('≈ 1 325,27 ₽');
        $soldOut = str_replace('16000 ₽ • 4 шт', 'нет в наличии', $buttons);
        Assert::same($runner->check($parser, 'admin', $soldOut)['status'], 'changed');
        $this->page(self::PRO)->assertOk()->assertSeeText('Нет в наличии')->assertDontSeeText('16 960 ₽')->assertDontSee('t.me/');
        $this->page(self::STORE)->assertDontSee('href="'.self::PRO.'"', false);
        $this->page(self::PRO.'-100')->assertDontSee('href="'.self::PRO.'"', false);
        Assert::same($runner->check($parser, 'admin', $buttons)['status'], 'changed');
        $this->page(self::STORE)->assertSee('href="'.self::PRO.'"', false)->assertSeeText('≈ 16 960 ₽');
        Http::assertNothingSent();
    }

    #[Test]
    public function test_account_with_included_kyc_is_not_a_verification_service_or_subscription(): void
    {
        $this->seed(ExampleCatalogSeeder::class);
        $items = collect($this->page('/tools')->assertOk()->merchants()['boloto']['items'])->keyBy('title');
        $account = $items['Готовый аккаунт с KYC'];
        $kyc = $items['KYC-верификация'];
        Assert::same($account['access'], 'account');
        Assert::true($account['kycIncluded']);
        Assert::same($items['Готовый аккаунт']['access'], 'account');
        Assert::false($items['Готовый аккаунт']['kycIncluded']);
        Assert::same($kyc['access'], 'kyc');
        Assert::false($kyc['kycIncluded']);
        Assert::same($items['ChatGPT Pro 200/X20']['access'], 'own');
        Assert::same($items['ChatGPT Business Invite']['access'], 'invite');
        Assert::same($items['Номер для Codex']['access'], 'other');
        Assert::same($items['Suno Pro']['access'], 'unknown');
        $this->page(self::STORE.'?type=kyc')->assertOk()->assertSeeText($kyc['title'])->assertDontSeeText($account['title']);
        $this->page(self::STORE.'?type=account')->assertOk()->assertSeeText($account['title'])->assertDontSeeText($kyc['title']);
        $this->page($account['path'])->assertSeeText('KYC включена')->assertSeeText('3 973,94 ₽')->assertViewHas('comparison', null);
        $this->page($kyc['path'])->assertSeeText('Разовая услуга проверки личности')->assertSeeText('3 699,40 ₽')->assertViewHas('comparison', null);
        $this->page(self::STORE.'?type=invalid')->assertNotFound();
        $this->page(self::STORE.'?type[]=kyc')->assertNotFound();
    }

    #[Test]
    public function test_imported_boloto_account_with_subscription_has_its_own_type(): void
    {
        $parser = new BolotoStore;
        $buttons = str_replace('Готовый аккаунт •', 'Аккаунт с подпиской Claude Pro •', $parser->editableSnapshot());
        Assert::same(app(ParserRunner::class)->check($parser, 'admin', $buttons)['status'], 'baseline');
        $this->page(self::STORE.'?type=account-subscription')->assertOk()->assertSeeText('Аккаунт с подпиской Claude Pro')
            ->assertDontSeeText('Готовый аккаунт с KYC');
    }

    #[Test]
    public function test_two_buttons_cannot_share_a_public_url(): void
    {
        Expect::exception(UnexpectedValueException::class);
        (new BolotoStore)->parse('{"ChatGPT":["ChatGPT Pro 200/X20 • 15700 ₽ • 4 шт","ChatGPT Pro • 123 ₽ • 1 шт"]}');
    }
}
