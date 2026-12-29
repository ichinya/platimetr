<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Merchants\MerchantOfferLinks;
use App\Domains\Pricing\TaxRegions;
use App\Models\Product;
use App\Models\ProductPlan;
use Database\Seeders\Examples\ExampleCatalogSeeder;
use Laratesto\Attribute\RefreshDatabase;
use MoonShine\Laravel\Models\MoonshineUser;
use Testo\Assert;
use Testo\Test;
use Tests\TestCase;

#[RefreshDatabase]
class CatalogUrlTest extends TestCase
{
    protected function setUpLaravel(): void
    {
        $this->withoutVite();
        $this->seed(ExampleCatalogSeeder::class);
        app(TaxRegions::class)->sync();
    }

    #[Test]
    public function test_catalog_and_plan_content_is_available_before_javascript_runs(): void
    {
        config(['app.url' => 'https://platimetr.ru']);
        $this->page('/find')->assertOk()
            ->assertSee('<link rel="canonical" href="https://platimetr.ru/find">', false)
            ->assertSee('href="/find/suno"', false)->assertSee('href="/find/claude"', false);

        $this->page('/find/suno/pro?utm_source=search')->assertOk()
            ->assertSee('<title>Suno Pro на месяц — цена и способы оплаты', false)
            ->assertSee('<h1>Suno Pro на месяц</h1>', false)
            ->assertSee('<meta name="description" content="Suno Pro на месяц стоит $10', false)
            ->assertSee('<link rel="canonical" href="https://platimetr.ru/find/suno/pro">', false)
            ->assertSee('property="og:url" content="https://platimetr.ru/find/suno/pro"', false)
            ->assertSee('itemtype="https://schema.org/BreadcrumbList"', false)
            ->assertDontSee('noindex');
    }

    #[Test]
    public function test_calculation_variants_keep_their_settings_without_creating_search_duplicates(): void
    {
        config(['app.url' => 'https://platimetr.ru']);
        $this->page('/find/chatgpt/pro/sg?months=9&pay=card')->assertOk()
            ->assertSee('data-tax="SG"', false)
            ->assertSee('<link rel="canonical" href="https://platimetr.ru/find/chatgpt/pro-200">', false);
        $this->page('/find/suno/pro/?months=9&pay=card')->assertMovedPermanently()
            ->assertRedirect('/find/suno/pro?months=9&pay=card');
        $this->page('/find/suno?invoice=1')->assertOk()
            ->assertSee('<meta name="robots" content="noindex, follow">', false);
        $this->page('/find?product=custom&q=PrivateName')->assertOk()
            ->assertSee('noindex, follow')->assertDontSee('PrivateName');
    }

    #[Test]
    public function test_a_plan_address_opens_the_exact_period_and_includes_links_to_other_periods(): void
    {
        $suno = Product::query()->where('slug', 'suno')->firstOrFail();
        $annual = ProductPlan::factory()->for($suno)->create([
            'name' => 'Pro (год)', 'period' => 'год', 'price_cents' => 9600,
        ]);
        $free = ProductPlan::factory()->for($suno)->create([
            'name' => 'Free', 'period' => 'бессрочно', 'price_cents' => 0,
        ]);

        $response = $this->page('/find/suno/pro-1y')->assertOk()
            ->assertViewHas('service', 'suno')->assertViewHas('selectedPlan', $annual->id)
            ->assertSee('data-service="suno"', false)->assertSee('data-plan="'.$annual->id.'"', false)
            ->assertSee('<h1>Suno Pro на год</h1>', false)->assertSeeText('стоит $96');
        $plans = $response->products()->firstOrFail('slug', 'suno')['plans'];
        Assert::same($plans->firstOrFail('id', $annual->id)['path'], '/find/suno/pro-1y');
        Assert::same($plans->firstOrFail('name', 'Pro')['path'], '/find/suno/pro');
        Assert::same($plans->firstOrFail('id', $free->id)['path'], '/find/suno/free');
        $this->page('/find/suno/free')->assertOk()->assertViewHas('selectedPlan', $free->id)
            ->assertSee('<title>Suno Free — бесплатный тариф', false);
        $this->page('/find/suno')->assertOk()->assertViewIs('plans')
            ->assertSee('href="https://suno.com/invite/@t6635377"', false)
            ->assertSee('rel="sponsored noopener noreferrer"', false)
            ->assertSeeTextInOrder(['Тарифы Suno', 'Pro', 'На месяц', '$10', 'Скидка 20% · $24', 'На год', '$96', 'Бесплатно'])
            ->assertSee('href="'.url('/find/suno/pro').'"', false)->assertDontSee('/find/suno/pro-1m')
            ->assertSee(url('/find/suno/pro-1y'))->assertSee(url('/find/suno/free'));
        $this->page('/find/suno/free-1m')->assertNotFound();
        $this->page('/find/suno/pro-1y-1m')->assertNotFound();
    }

    #[Test]
    public function test_yearly_savings_compare_only_published_terms_of_the_same_plan(): void
    {
        $claude = Product::query()->where('slug', 'claude')->firstOrFail();
        $annual = ProductPlan::factory()->for($claude)->create([
            'name' => 'Pro (год)', 'period' => 'год', 'price_cents' => 20_000,
        ]);
        $this->page('/find/claude')->assertOk()->assertSee(url('/find/claude/pro-1y'))
            ->assertDontSeeText('Скидка ');

        $monthly = ProductPlan::factory()->for($claude)->create(['name' => 'Pro', 'price_cents' => 2000]);
        $monthly->update(['name' => 'Новый Pro']);
        $this->page('/find/claude')->assertOk()
            ->assertSeeTextInOrder(['Новый Pro', '$20', 'Скидка 16,7% · $40', 'На год', '$200', 'Max', '$100'])
            ->assertSee(url('/find/claude/pro'))->assertSee(url('/find/claude/pro-1y'));

        $annual->update(['price_cents' => 24_000]);
        $this->page('/find/claude')->assertSeeText('$240')->assertDontSeeText('Скидка ');
        $annual->update(['price_cents' => 25_000]);
        $this->page('/find/claude')->assertSeeText('$250')->assertDontSeeText('Скидка ');
        $annual->update(['is_published' => false, 'price_cents' => 20_000]);
        $this->page('/find/claude')->assertDontSee('/find/claude/pro-1y')->assertDontSeeText('Скидка ');
    }

    #[Test]
    public function test_picker_keeps_custom_periods_and_calculates_savings_to_the_cent_for_twelve_months(): void
    {
        $product = Product::factory()->create(['name' => 'Music', 'slug' => 'music']);
        ProductPlan::factory()->for($product)->create(['name' => 'Pro', 'period' => '1 месяц', 'price_cents' => 1999]);
        ProductPlan::factory()->for($product)->create(['name' => 'Pro (12 месяцев)', 'period' => '12 месяцев', 'price_cents' => 19_999]);
        ProductPlan::factory()->for($product)->create(['name' => 'Week', 'period' => 'неделя', 'price_cents' => 500]);

        $this->page('/find/music')->assertOk()->assertSeeTextInOrder([
            'Pro', 'На месяц', '$19,99', 'Скидка 16,6% · $39,89', 'На год', '$199,99', 'Неделя', 'Week', '$5',
        ])->assertSee(url('/find/music/pro-1y'));
    }

    #[Test]
    public function test_a_service_with_one_published_plan_still_offers_an_explicit_choice(): void
    {
        $product = Product::factory()->create(['name' => 'Music', 'slug' => 'music']);
        ProductPlan::factory()->for($product)->create(['name' => 'API', 'price_cents' => null, 'period' => 'пополнение']);
        ProductPlan::factory()->for($product)->create(['name' => 'Скрытый тариф', 'is_published' => false]);

        $this->page('/find/music')->assertOk()->assertSeeText('Тарифы Music')
            ->assertSeeText('Своя сумма')->assertDontSeeText('Скрытый тариф');
    }

    #[Test]
    public function test_short_chatgpt_pro_link_opens_the_monthly_pro_200_plan_only_while_published(): void
    {
        $plan = ProductPlan::query()->where('name', 'Pro 200')->firstOrFail();
        $this->page('/find/chatgpt/pro')->assertOk()->assertViewHas('selectedPlan', $plan->id);

        $plan->update(['is_published' => false]);
        $this->page('/find/chatgpt/pro')->assertNotFound();
        $this->page('/find/chatgpt/pro/singapore')->assertNotFound();
    }

    #[Test]
    public function test_tax_links_select_a_region_or_request_a_us_rate_without_assuming_zero(): void
    {
        $plan = ProductPlan::query()->where('name', 'Pro 200')->firstOrFail();
        foreach ([
            'singapore' => 'SG', 'SG' => 'SG', 'Сингапур' => 'SG', 'germany' => 'DE',
            'usa' => 'US', 'us' => 'US', 'США' => 'US', 'us-or' => 'US-OR', 'oregon' => 'US-OR',
        ] as $segment => $mode) {
            $response = $this->page('/find/chatgpt/pro/'.rawurlencode($segment))->assertOk()
                ->assertViewHas('selectedPlan', $plan->id)
                ->assertSee('data-tax="'.$mode.'" data-tax-value=""', false);
            $plans = $response->products()->firstOrFail('slug', 'chatgpt')['plans'];
            Assert::same($plans->firstOrFail('id', $plan->id)['path'], '/find/chatgpt/pro');
        }
    }

    #[Test]
    public function test_tax_links_accept_explicit_zero_and_decimal_percentages(): void
    {
        foreach ([
            '0' => '0', '9' => '9', 'tax-8.875' => '8.875', 'налог-8,5' => '8.5',
            'налог 9' => '9', 'tax9' => '9', 'nalog-10.1234' => '10.1234', '100' => '100',
        ] as $segment => $rate) {
            $this->page('/find/suno/pro/'.rawurlencode((string) $segment))->assertOk()
                ->assertSee('data-tax="custom" data-tax-value="'.$rate.'"', false);
        }

        $this->page('/find/suno/pro')->assertOk()->assertViewHas('tax', null);
    }

    #[Test]
    public function test_invalid_tax_links_never_fall_back_to_an_untaxed_estimate(): void
    {
        foreach (['unknown', 'tax', 'tax--1', '-1', '101', '100.0001', '1.23456', '1e1', 'usa/9'] as $segment) {
            $this->page('/find/suno/pro/'.$segment)->assertNotFound();
        }

        $this->page('/find/suno/missing/9')->assertNotFound();
        $this->page('/find/suno/9')->assertNotFound();
        $this->page('/find?product=suno&tax=9')->assertRedirect('/find/suno');
    }

    #[Test]
    public function test_old_paths_redirect_to_the_prefixed_service_or_explicit_plan(): void
    {
        $this->page('/suno')->assertMovedPermanently()->assertRedirect('/find/suno');
        $this->page('/suno/pro-1m')->assertRedirect('/find/suno/pro');
        $this->page('/chatgpt/pro-200-1m?example=boloto')->assertRedirect('/find/chatgpt/pro-200?example=boloto');
        $this->page('/claude/max-5x-1m?example=1')->assertRedirect('/find/claude/max');
        $this->page('/find/claude/max-5x-1m')->assertRedirect('/find/claude/max');
        $this->page('/find/claude/max-5x-1m/0')->assertRedirect('/find/claude/max/0');
        $this->page('/suno/missing')->assertNotFound();
        $this->page('/find/find/suno/pro')->assertNotFound();
    }

    #[Test]
    public function test_monthly_bookmarks_redirect_once_with_tax_and_renewal_parameters(): void
    {
        $this->page('/find/suno/pro-1m')->assertMovedPermanently()->assertRedirect('/find/suno/pro');
        $this->page('/find/suno/pro-1m/sg?months=9&pay=card')->assertMovedPermanently()
            ->assertRedirect('/find/suno/pro/sg?months=9&pay=card');
        $this->page('/find/suno/pro/sg?months=9&pay=card')->assertOk()->assertViewHas('tax', ['mode' => 'SG']);
        $this->page('/find/claude/max-1m/tax-8.875')->assertMovedPermanently()->assertRedirect('/find/claude/max/tax-8.875');
        $this->page('/find/chatgpt/pro-200-1m/0')->assertMovedPermanently()->assertRedirect('/find/chatgpt/pro-200/0');
        $this->page('/find/suno/pro-1m/101')->assertNotFound();
        $this->page('/find/suno/unknown-1m')->assertNotFound();
    }

    #[Test]
    public function test_only_monthly_periods_omit_the_duration_and_service_actions_stay_reserved(): void
    {
        foreach ([
            'месяц' => 'pro', 'календарный месяц' => 'pro', '1 месяц' => 'pro',
            '3 месяца' => 'pro-3m', '9 месяцев' => 'pro-9m', 'год' => 'pro-1y',
            '12 месяцев' => 'pro-1y', '18 месяцев' => 'pro-18m', '2 года' => 'pro-2y',
        ] as $period => $slug) {
            Assert::same(ProductPlan::catalogSlug('Pro ('.$period.')', $period), $slug);
        }

        Assert::same(ProductPlan::catalogSlug('KYC', 'месяц'), 'kyc-plan');
        Assert::same(ProductPlan::catalogSlug('Account', 'месяц'), 'account-plan');
    }

    #[Test]
    public function test_monthly_and_annual_slugs_keep_the_same_parent_plan_after_editing_the_title(): void
    {
        $suno = Product::query()->where('slug', 'suno')->firstOrFail();
        $monthly = $suno->plans()->where('slug', 'pro')->firstOrFail();
        $monthly->forceFill(['name' => 'Авторский тариф'])->save();
        $yearly = ProductPlan::factory()->for($suno)->create(['name' => 'Pro (год)', 'period' => 'год']);
        Assert::same($yearly->plan_id, $monthly->plan_id);
        $this->page('/find/suno/pro')->assertOk()->assertViewHas('selectedPlan', $monthly->id);
        Assert::same($monthly->refresh()->name, 'Авторский тариф');
        Assert::same($yearly->refresh()->slug, 'pro-1y');
        Assert::true(MerchantOfferLinks::forShop('boloto')->where(['offer_key' => 'suno-pro', 'plan_id' => $monthly->plan_id])->exists());
        Assert::same($monthly->refresh()->slug, 'pro');
    }

    #[Test]
    public function test_legacy_links_redirect_to_the_published_plan_and_keep_example_parameters(): void
    {
        $plan = ProductPlan::query()->where('name', 'Pro 200')->firstOrFail();
        $this->page('/find?product=chatgpt&plan='.$plan->id)->assertRedirect('/find/chatgpt/pro-200');
        $this->page('/find?product=chatgpt&tariff=Pro%20200&example=boloto')
            ->assertRedirect('/find/chatgpt/pro-200?example=boloto');
        $this->page('/find?product=claude&example=1')->assertRedirect('/find/claude/max');
        $this->page('/find?product=suno')->assertRedirect('/find/suno');
        $this->page('/find/chatgpt/pro-200?plan=999')->assertOk()->assertViewHas('selectedPlan', $plan->id);
        $this->page('/tools')->assertOk()->assertSee('/find/chatgpt/pro-200?example=boloto');
    }

    #[Test]
    public function test_old_example_links_do_not_expose_the_invoice_or_bypass_publication(): void
    {
        $claude = Product::query()->where('slug', 'claude')->firstOrFail();
        $max = $claude->plans()->where('slug', 'max')->firstOrFail();
        ProductPlan::factory()->for($claude)->create(['name' => 'Other', 'price_cents' => 10_000]);

        $this->page('/find/claude')->assertOk()->assertSeeText('$100')
            ->assertDontSee('max-5x-1m')->assertDontSeeText('115,96')->assertDontSeeText('Календарный месяц');
        $this->page('/find/claude/max-1m?example=1')->assertRedirect('/find/claude/max');
        $this->page('/find/claude/max-1m/sg?example=1&ref=start')->assertRedirect('/find/claude/max/sg?ref=start');
        $response = $this->page('/find/claude/max')->assertOk()->assertViewHas('selectedPlan', $max->id)
            ->assertDontSee('referenceInvoice')->assertDontSee('totalSgdCents')->assertDontSee('equivalentCents');
        $plans = $response->products()->firstOrFail('slug', 'claude')['plans'];
        Assert::same($plans->firstOrFail('id', $max->id)['amount'], '100.00');
        Assert::null($plans->firstOrFail('id', $max->id)['regionalPrices']);
        Assert::null($plans->firstOrFail('name', 'Other')['regionalPrices']);

        $max->update(['is_published' => false]);
        $this->page('/find/claude/max-5x-1m?example=1')->assertNotFound();
        $this->page('/find/claude/max')->assertNotFound();
    }

    #[Test]
    public function test_unpublished_unknown_and_cross_service_plans_do_not_select_another_price(): void
    {
        $plan = ProductPlan::query()->where('name', 'Pro 200')->firstOrFail();
        $this->page('/find/suno/pro-200')->assertNotFound();
        $this->page('/find?product=suno&plan='.$plan->id)->assertNotFound();
        $this->page('/find/suno/missing')->assertNotFound();
        $this->page('/find/nonexistent')->assertNotFound();
        $plan->update(['is_published' => false]);
        $this->page('/find/chatgpt/pro-200')->assertNotFound();
        $this->page('/find?product=chatgpt&tariff=Pro%20200')->assertNotFound();
        $this->page('/find/chatgpt')->assertOk()->assertSee(url('/find/chatgpt/plus'))
            ->assertDontSee(url('/find/chatgpt/pro-200'));
        $plan->product->update(['is_published' => false]);
        $this->page('/find/chatgpt/plus')->assertNotFound();
        $this->page('/find/chatgpt')->assertNotFound();
    }

    #[Test]
    public function test_generated_addresses_are_stable_across_edits_and_unique_within_the_service(): void
    {
        $product = Product::factory()->create(['slug' => 'other']);
        $first = ProductPlan::factory()->for($product)->create(['name' => 'Pro']);
        $second = ProductPlan::factory()->for($product)->create(['name' => 'Pro!']);
        Assert::same($first->slug, 'pro');
        Assert::same($second->slug, 'pro-2');
        $first->update(['name' => 'Изменённый Pro', 'price_cents' => 1955]);
        $this->page('/find/other/pro')->assertOk()->assertViewHas('selectedPlan', $first->id);
        $this->page('/find/other/pro-2')->assertOk()->assertViewHas('selectedPlan', $second->id);
    }

    #[Test]
    public function test_service_without_plans_custom_search_and_system_routes_still_work(): void
    {
        Product::factory()->create(['slug' => 'no-plans']);
        $this->page('/find/no-plans')->assertOk()->assertViewHas('service', 'no-plans')->assertViewHas('selectedPlan', null);
        $this->page('/find?product=no-plans')->assertRedirect('/find/no-plans');
        $this->page('/find?product=custom&q=Music')->assertOk()->assertViewHas('service', null);
        $this->page('/find?q=Suno')->assertOk();
        $this->page('/up')->assertOk();
        $this->page('/admin')->assertRedirect(route('moonshine.login'));
        $this->page('/admin/login')->assertOk();
        $this->page('/tools')->assertOk()->assertViewIs('tools');
    }

    #[Test]
    public function test_an_administrator_cannot_assign_a_reserved_public_path_to_a_service(): void
    {
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        foreach (['admin', 'find', 'tools', 'cards', 'up', 'custom', 'storage', 'build'] as $slug) {
            $this->postJson('/admin/resource/product-resource/crud', [
                'slug' => $slug, 'name' => 'Service', 'sort_order' => 1,
            ])->assertUnprocessable()->assertJsonValidationErrors('slug');
        }
    }
}
