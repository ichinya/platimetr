<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Merchants\MerchantCatalog;
use App\Domains\Merchants\Providers\Boloto;
use App\Models\ProductPlan;
use App\Parsers\Merchants\BolotoStore;
use App\Parsers\ParserRunner;
use Database\Seeders\Examples\ExampleCatalogSeeder;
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
    public function test_only_available_offers_are_listed_and_sold_out_bookmarks_still_open(): void
    {
        $this->page('/shops')->assertRedirect(route('tools').'#shops');
        $store = $this->page(self::STORE)->assertOk()->assertSeeText('Витрина «Болота»');
        $items = app(MerchantCatalog::class)->get(app(Boloto::class), includeUnavailable: true)['items'];
        Assert::count(array_unique(array_column($items, 'path')), 41);
        Assert::same($this->page('/tools')->assertOk()->viewData('merchants')['boloto']['items'], array_values(array_filter($items, fn (array $item): bool => $item['stock'] > 0)));
        $store->assertDontSeeText('Muse AI')->assertDontSeeText('Нет в наличии');
        foreach ($items as $item) {
            Assert::string($item['path'])->matchesRegex('~^/shops/boloto/[a-z0-9]+(?:-[a-z0-9]+)*$~D');
            $page = $this->page($item['path'])->assertOk()->assertSeeText($item['title']);
            Assert::same($page->viewData('item'), $item);
            if ($item['stock'] === 0) {
                $store->assertDontSee('href="'.$item['path'].'"', false);
                $page->assertSeeText('Нет в наличии')->assertDontSeeText('Цена витрины')->assertDontSee('t.me/');
                Assert::null($item['quote']);
            } else {
                $store->assertSee('href="'.$item['path'].'"', false);
            }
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
            ->assertSeeText('20.12.2026')->assertSeeText('В наличии 4 шт.')
            ->assertSeeText('15 700 ₽')->assertSeeText('Комиссия 6% +942 ₽')->assertSeeText('16 642 ₽')
            ->assertSeeText('По чеку')->assertSeeText('≈ 16 799 ₽')->assertSeeText('≈ 15 229 ₽')
            ->assertSee('/find/chatgpt/pro-200')->assertSee('https://t.me/BolotoStore_bot');
        $item = $page->viewData('item');
        Assert::same($item['path'], self::PRO);
        Assert::same(collect($this->page('/find/chatgpt/pro')->viewData('merchants')['boloto']['items'])->firstWhere('plan', 'Pro 200'), $item);
        foreach ([100 => 10, 500 => 50] as $amount => $multiplier) {
            $page->assertSee(self::PRO.'-'.$amount);
            $this->page(self::PRO.'-'.$amount)->assertOk()->assertSeeText("ChatGPT Pro {$amount}/X{$multiplier}")
                ->assertDontSeeText('По чеку')->assertDontSeeText('на вашем аккаунте');
        }
        ProductPlan::where('slug', 'pro-200')->update(['is_published' => false]);
        $this->page(self::PRO)->assertOk()->assertViewHas('comparison', null);
    }

    #[Test]
    public function test_checkout_and_estimates_come_from_the_same_snapshot(): void
    {
        $gemini = $this->page(self::STORE.'/gemini-pro')->assertOk()
            ->assertSeeText('2 109,40 ₽')->assertSeeText('2 129,30 ₽')->assertSeeText('По счёту')->viewData('item');
        Assert::true($gemini['own']);
        Assert::same($gemini['quote'], [
            'sbpFee' => 11940, 'cardFee' => 13930, 'receipt' => false, 'checkout' => true,
            'sbp' => 210940, 'card' => 212930, 'crypto' => 193030,
        ]);
        $this->page(self::STORE.'/suno-pro')->assertOk()
            ->assertSeeText('≈ 1 325 ₽')->assertSeeText('≈ 1 337,50 ₽')->assertDontSeeText('на вашем аккаунте');
    }

    #[Test]
    public function test_gemini_pro_only_offers_available_terms_even_for_a_sold_out_bookmark(): void
    {
        $store = $this->page(self::STORE)->assertOk()->assertSeeTextInOrder([
            'Gemini Pro', '1 мес.', '2 109,40 ₽',
        ])->assertDontSee('gemini-pro-3-mes')->assertDontSeeText('Нет в наличии');
        Assert::same(substr_count($store->getContent(), 'Gemini Pro'), 1);

        $page = $this->page(self::STORE.'/gemini-pro-3-mes?months=12')->assertOk()
            ->assertSee('<h1>Gemini Pro</h1>', false)->assertSee('data-months="3"', false);
        $terms = $page->viewData('terms');
        Assert::same($terms->pluck('months')->all(), [1]);
        Assert::same($terms->pluck('plan')->unique()->all(), ['Pro']);
        Assert::same($terms->first()['quote']['sbp'], 210940);
        Assert::same($this->page(self::STORE.'/gemini-pro')->viewData('terms')->all(), $terms->all());
        Assert::blank($this->page(self::STORE.'/gemini-plus-6-mes')->viewData('terms'));
    }

    #[Test]
    public function test_imported_terms_keep_the_plan_and_calculate_fees_for_each_purchase(): void
    {
        $parser = new BolotoStore;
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
        $terms = $this->page(self::STORE.'/gemini-pro')->assertOk()->viewData('terms');
        Assert::same($terms->pluck('months')->all(), [1, 3, 7]);
        $allTerms = collect(app(Boloto::class)->snapshot()['items'])->where('service', 'gemini')->where('plan', 'Pro');
        Assert::same($allTerms->pluck('months')->sort()->values()->all(), [1, 3, 7, 12, 18, 24]);
        $quarter = $terms[1];
        Assert::same($quarter['quote']['sbp'], 530000);
        Assert::same($quarter['quote']['card'], 535000);
        Assert::same($quarter['quote']['crypto'], 485000);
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
        $items = collect($this->page('/tools')->assertOk()->viewData('merchants')['boloto']['items'])->keyBy('title');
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
