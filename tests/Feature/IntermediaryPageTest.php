<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Merchants\MerchantCatalog;
use App\Domains\Merchants\Providers\Boloto;
use App\Models\ProductPlan;
use App\Parsers\Merchants\BolotoStore;
use App\Parsers\ParserRunner;
use Database\Seeders\Examples\ExampleCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use UnexpectedValueException;

class IntermediaryPageTest extends TestCase
{
    use RefreshDatabase;

    private const string STORE = '/shops/boloto';

    private const string PRO = self::STORE.'/chatgpt-pro';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        Http::fake();
    }

    public function test_only_available_offers_are_listed_and_sold_out_bookmarks_still_open(): void
    {
        $this->get('/shops')->assertRedirect(route('tools').'#shops');
        $store = $this->get(self::STORE)->assertOk()->assertSeeText('Витрина «Болота»');
        $items = app(MerchantCatalog::class)->get(app(Boloto::class), includeUnavailable: true)['items'];
        $this->assertCount(41, array_unique(array_column($items, 'path')));
        $this->assertSame(array_values(array_filter($items, fn (array $item): bool => $item['stock'] > 0)),
            $this->get('/tools')->assertOk()->viewData('merchants')['boloto']['items']);
        $store->assertDontSeeText('Muse AI')->assertDontSeeText('Нет в наличии');
        foreach ($items as $item) {
            $this->assertMatchesRegularExpression('~^/shops/boloto/[a-z0-9]+(?:-[a-z0-9]+)*$~D', $item['path']);
            $page = $this->get($item['path'])->assertOk()->assertSeeText($item['title']);
            $this->assertSame($item, $page->viewData('item'));
            if ($item['stock'] === 0) {
                $store->assertDontSee('href="'.$item['path'].'"', false);
                $page->assertSeeText('Нет в наличии')->assertDontSeeText('Цена витрины')->assertDontSee('t.me/');
                $this->assertNull($item['quote']);
            } else {
                $store->assertSee('href="'.$item['path'].'"', false);
            }
        }
        $this->get(self::STORE.'/unknown')->assertNotFound();
        $this->get('/shops/other/chatgpt-pro')->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_chatgpt_pro_opens_the_paid_variant_and_compares_only_to_a_published_plan(): void
    {
        $this->seed(ExampleCatalogSeeder::class);
        $page = $this->get(self::PRO)->assertOk()
            ->assertSeeText('ChatGPT Pro 200/X20')->assertSeeText('на вашем аккаунте')
            ->assertSeeText('20.12.2026')->assertSeeText('В наличии 4 шт.')
            ->assertSeeText('15 700 ₽')->assertSeeText('Комиссия 6% +942 ₽')->assertSeeText('16 642 ₽')
            ->assertSeeText('По чеку')->assertSeeText('≈ 16 799 ₽')->assertSeeText('≈ 15 229 ₽')
            ->assertSee('/find/chatgpt/pro-200')->assertSee('https://t.me/BolotoStore_bot');
        $item = $page->viewData('item');
        $this->assertSame(self::PRO, $item['path']);
        $this->assertSame($item, collect($this->get('/find/chatgpt/pro')->viewData('merchants')['boloto']['items'])->firstWhere('plan', 'Pro 200'));
        foreach ([100 => 10, 500 => 50] as $amount => $multiplier) {
            $page->assertSee(self::PRO.'-'.$amount);
            $this->get(self::PRO.'-'.$amount)->assertOk()->assertSeeText("ChatGPT Pro {$amount}/X{$multiplier}")
                ->assertDontSeeText('По чеку')->assertDontSeeText('на вашем аккаунте');
        }
        ProductPlan::where('slug', 'pro-200')->update(['is_published' => false]);
        $this->get(self::PRO)->assertOk()->assertViewHas('comparison', null);
    }

    public function test_checkout_and_estimates_come_from_the_same_snapshot(): void
    {
        $gemini = $this->get(self::STORE.'/gemini-pro')->assertOk()
            ->assertSeeText('2 109,40 ₽')->assertSeeText('2 129,30 ₽')->assertSeeText('По счёту')->viewData('item');
        $this->assertTrue($gemini['own']);
        $this->assertSame([
            'sbpFee' => 11940, 'cardFee' => 13930, 'receipt' => false, 'checkout' => true,
            'sbp' => 210940, 'card' => 212930, 'crypto' => 193030,
        ], $gemini['quote']);
        $this->get(self::STORE.'/suno-pro')->assertOk()
            ->assertSeeText('≈ 1 325 ₽')->assertSeeText('≈ 1 337,50 ₽')->assertDontSeeText('на вашем аккаунте');
    }

    public function test_gemini_pro_only_offers_available_terms_even_for_a_sold_out_bookmark(): void
    {
        $store = $this->get(self::STORE)->assertOk()->assertSeeTextInOrder([
            'Gemini Pro', '1 мес.', '2 109,40 ₽',
        ])->assertDontSee('gemini-pro-3-mes')->assertDontSeeText('Нет в наличии');
        $this->assertSame(1, substr_count($store->getContent(), 'Gemini Pro'));

        $page = $this->get(self::STORE.'/gemini-pro-3-mes?months=12')->assertOk()
            ->assertSee('<h1>Gemini Pro</h1>', false)->assertSee('data-months="3"', false);
        $terms = $page->viewData('terms');
        $this->assertSame([1], $terms->pluck('months')->all());
        $this->assertSame(['Pro'], $terms->pluck('plan')->unique()->all());
        $this->assertSame(210940, $terms->first()['quote']['sbp']);
        $this->assertSame($terms->all(), $this->get(self::STORE.'/gemini-pro')->viewData('terms')->all());
        $this->assertEmpty($this->get(self::STORE.'/gemini-plus-6-mes')->viewData('terms'));
    }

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
        $this->assertSame('baseline', $result['status']);
        $terms = $this->get(self::STORE.'/gemini-pro')->assertOk()->viewData('terms');
        $this->assertSame([1, 3, 7], $terms->pluck('months')->all());
        $allTerms = collect(app(Boloto::class)->snapshot()['items'])->where('service', 'gemini')->where('plan', 'Pro');
        $this->assertSame([1, 3, 7, 12, 18, 24], $allTerms->pluck('months')->sort()->values()->all());
        $quarter = $terms[1];
        $this->assertSame(530000, $quarter['quote']['sbp']);
        $this->assertSame(535000, $quarter['quote']['card']);
        $this->assertSame(485000, $quarter['quote']['crypto']);
        $this->assertFalse($quarter['quote']['checkout']);
        $this->assertFalse($quarter['monthly']);
        $this->get(self::STORE)->assertOk()->assertSeeText('≈ 1 766,67 ₽/мес.');
        Http::assertNothingSent();
    }

    public function test_admin_price_and_stock_changes_keep_the_link_and_do_not_reuse_the_old_receipt(): void
    {
        $parser = new BolotoStore;
        $buttons = str_replace(['15700 ₽', '1250 ₽'], ['16000 ₽', '1250,25 ₽'], $parser->editableSnapshot());
        $runner = app(ParserRunner::class);
        $this->assertSame('baseline', $runner->check($parser, 'admin', $buttons)['status']);
        $this->get(self::PRO)->assertOk()->assertSeeText('≈ 16 960 ₽')->assertDontSeeText('По чеку')->assertDontSeeText('16 642 ₽');
        $this->get(self::STORE.'/suno-pro')->assertOk()->assertSeeText('≈ 1 325,27 ₽');
        $soldOut = str_replace('16000 ₽ • 4 шт', 'нет в наличии', $buttons);
        $this->assertSame('changed', $runner->check($parser, 'admin', $soldOut)['status']);
        $this->get(self::PRO)->assertOk()->assertSeeText('Нет в наличии')->assertDontSeeText('16 960 ₽')->assertDontSee('t.me/');
        $this->get(self::STORE)->assertDontSee('href="'.self::PRO.'"', false);
        $this->get(self::PRO.'-100')->assertDontSee('href="'.self::PRO.'"', false);
        $this->assertSame('changed', $runner->check($parser, 'admin', $buttons)['status']);
        $this->get(self::STORE)->assertSee('href="'.self::PRO.'"', false)->assertSeeText('≈ 16 960 ₽');
        Http::assertNothingSent();
    }

    public function test_account_with_included_kyc_is_not_a_verification_service_or_subscription(): void
    {
        $this->seed(ExampleCatalogSeeder::class);
        $items = collect($this->get('/tools')->assertOk()->viewData('merchants')['boloto']['items'])->keyBy('title');
        $account = $items['Готовый аккаунт с KYC'];
        $kyc = $items['KYC-верификация'];
        $this->assertSame('account', $account['access']);
        $this->assertTrue($account['kycIncluded']);
        $this->assertSame('account', $items['Готовый аккаунт']['access']);
        $this->assertFalse($items['Готовый аккаунт']['kycIncluded']);
        $this->assertSame('kyc', $kyc['access']);
        $this->assertFalse($kyc['kycIncluded']);
        $this->assertSame('own', $items['ChatGPT Pro 200/X20']['access']);
        $this->assertSame('invite', $items['ChatGPT Business Invite']['access']);
        $this->assertSame('other', $items['Номер для Codex']['access']);
        $this->assertSame('unknown', $items['Suno Pro']['access']);
        $this->get(self::STORE.'?type=kyc')->assertOk()->assertSeeText($kyc['title'])->assertDontSeeText($account['title']);
        $this->get(self::STORE.'?type=account')->assertOk()->assertSeeText($account['title'])->assertDontSeeText($kyc['title']);
        $this->get($account['path'])->assertSeeText('KYC включена')->assertSeeText('3 973,94 ₽')->assertViewHas('comparison', null);
        $this->get($kyc['path'])->assertSeeText('Разовая услуга проверки личности')->assertSeeText('3 699,40 ₽')->assertViewHas('comparison', null);
        $this->get(self::STORE.'?type=invalid')->assertNotFound();
        $this->get(self::STORE.'?type[]=kyc')->assertNotFound();
    }

    public function test_imported_boloto_account_with_subscription_has_its_own_type(): void
    {
        $parser = new BolotoStore;
        $buttons = str_replace('Готовый аккаунт •', 'Аккаунт с подпиской Claude Pro •', $parser->editableSnapshot());
        $this->assertSame('baseline', app(ParserRunner::class)->check($parser, 'admin', $buttons)['status']);
        $this->get(self::STORE.'?type=account-subscription')->assertOk()->assertSeeText('Аккаунт с подпиской Claude Pro')
            ->assertDontSeeText('Готовый аккаунт с KYC');
    }

    public function test_two_buttons_cannot_share_a_public_url(): void
    {
        $this->expectException(UnexpectedValueException::class);
        (new BolotoStore)->parse('{"ChatGPT":["ChatGPT Pro 200/X20 • 15700 ₽ • 4 шт","ChatGPT Pro • 123 ₽ • 1 шт"]}');
    }
}
