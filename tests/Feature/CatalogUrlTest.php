<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Merchants\MerchantOfferLinks;
use App\Models\Product;
use App\Models\ProductPlan;
use Database\Seeders\Examples\ExampleCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use MoonShine\Laravel\Models\MoonshineUser;
use Tests\TestCase;

class CatalogUrlTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(ExampleCatalogSeeder::class);
    }

    public function test_a_plan_address_opens_the_exact_period_and_includes_links_to_other_periods(): void
    {
        $suno = Product::where('slug', 'suno')->firstOrFail();
        $annual = ProductPlan::factory()->for($suno)->create([
            'name' => 'Pro (год)', 'period' => 'год', 'price_cents' => 9600,
        ]);
        $free = ProductPlan::factory()->for($suno)->create([
            'name' => 'Free', 'period' => 'бессрочно', 'price_cents' => 0,
        ]);

        $response = $this->get('/find/suno/pro-1y')->assertOk()
            ->assertViewHas('service', 'suno')->assertViewHas('selectedPlan', $annual->id)
            ->assertSee('data-service="suno"', false)->assertSee('data-plan="'.$annual->id.'"', false);
        $plans = $response->viewData('products')->firstWhere('slug', 'suno')['plans'];
        $this->assertSame('/find/suno/pro-1y', $plans->firstWhere('id', $annual->id)['path']);
        $this->assertSame('/find/suno/pro', $plans->firstWhere('name', 'Pro')['path']);
        $this->assertSame('/find/suno/free', $plans->firstWhere('id', $free->id)['path']);
        $this->get('/find/suno/free')->assertOk()->assertViewHas('selectedPlan', $free->id);
        $this->get('/find/suno')->assertOk()->assertViewIs('plans')
            ->assertSeeTextInOrder(['Тарифы Suno', 'На месяц', 'Pro', '$10', 'На год', 'Pro', '$96', 'Бесплатно'])
            ->assertSee('href="'.url('/find/suno/pro').'"', false)->assertDontSee('/find/suno/pro-1m')
            ->assertSee(url('/find/suno/pro-1y'))->assertSee(url('/find/suno/free'));
        $this->get('/find/suno/free-1m')->assertNotFound();
        $this->get('/find/suno/pro-1y-1m')->assertNotFound();
    }

    public function test_a_service_with_one_published_plan_still_offers_an_explicit_choice(): void
    {
        $product = Product::factory()->create(['name' => 'Music', 'slug' => 'music']);
        ProductPlan::factory()->for($product)->create(['name' => 'API', 'price_cents' => null, 'period' => 'пополнение']);
        ProductPlan::factory()->for($product)->create(['name' => 'Скрытый тариф', 'is_published' => false]);

        $this->get('/find/music')->assertOk()->assertSeeText('Тарифы Music')
            ->assertSeeText('Своя сумма')->assertDontSeeText('Скрытый тариф');
    }

    public function test_short_chatgpt_pro_link_opens_the_monthly_pro_200_plan_only_while_published(): void
    {
        $plan = ProductPlan::whereName('Pro 200')->firstOrFail();
        $this->get('/find/chatgpt/pro')->assertOk()->assertViewHas('selectedPlan', $plan->id);

        $plan->update(['is_published' => false]);
        $this->get('/find/chatgpt/pro')->assertNotFound();
        $this->get('/find/chatgpt/pro/singapore')->assertNotFound();
    }

    public function test_tax_links_select_a_region_or_request_a_us_rate_without_assuming_zero(): void
    {
        $plan = ProductPlan::whereName('Pro 200')->firstOrFail();
        foreach ([
            'singapore' => 'SG', 'SG' => 'SG', 'Сингапур' => 'SG', 'germany' => 'DE',
            'usa' => 'US', 'us' => 'US', 'США' => 'US', 'us-or' => 'US-OR', 'oregon' => 'US-OR',
        ] as $segment => $mode) {
            $response = $this->get('/find/chatgpt/pro/'.rawurlencode($segment))->assertOk()
                ->assertViewHas('selectedPlan', $plan->id)
                ->assertSee('data-tax="'.$mode.'" data-tax-value=""', false);
            $plans = $response->viewData('products')->firstWhere('slug', 'chatgpt')['plans'];
            $this->assertSame('/find/chatgpt/pro', $plans->firstWhere('id', $plan->id)['path']);
        }
    }

    public function test_tax_links_accept_explicit_zero_and_decimal_percentages(): void
    {
        foreach ([
            '0' => '0', '9' => '9', 'tax-8.875' => '8.875', 'налог-8,5' => '8.5',
            'налог 9' => '9', 'tax9' => '9', 'nalog-10.1234' => '10.1234', '100' => '100',
        ] as $segment => $rate) {
            $this->get('/find/suno/pro/'.rawurlencode((string) $segment))->assertOk()
                ->assertSee('data-tax="custom" data-tax-value="'.$rate.'"', false);
        }

        $this->get('/find/suno/pro')->assertOk()->assertViewHas('tax', null);
    }

    public function test_invalid_tax_links_never_fall_back_to_an_untaxed_estimate(): void
    {
        foreach (['unknown', 'tax', 'tax--1', '-1', '101', '100.0001', '1.23456', '1e1', 'usa/9'] as $segment) {
            $this->get('/find/suno/pro/'.$segment)->assertNotFound();
        }

        $this->get('/find/suno/missing/9')->assertNotFound();
        $this->get('/find/suno/9')->assertNotFound();
        $this->get('/find?product=suno&tax=9')->assertRedirect('/find/suno');
    }

    public function test_old_paths_redirect_to_the_prefixed_service_or_explicit_plan(): void
    {
        $this->get('/suno')->assertRedirect('/find/suno');
        $this->get('/suno/pro-1m')->assertRedirect('/find/suno/pro');
        $this->get('/chatgpt/pro-200-1m?example=boloto')->assertRedirect('/find/chatgpt/pro-200?example=boloto');
        $this->get('/claude/max-5x-1m?example=1')->assertRedirect('/find/claude/max');
        $this->get('/find/claude/max-5x-1m')->assertRedirect('/find/claude/max');
        $this->get('/find/claude/max-5x-1m/0')->assertRedirect('/find/claude/max/0');
        $this->get('/suno/missing')->assertNotFound();
        $this->get('/find/find/suno/pro')->assertNotFound();
    }

    public function test_monthly_bookmarks_redirect_once_with_tax_and_renewal_parameters(): void
    {
        $this->get('/find/suno/pro-1m')->assertStatus(301)->assertRedirect('/find/suno/pro');
        $this->get('/find/suno/pro-1m/sg?months=9&pay=card')->assertStatus(301)
            ->assertRedirect('/find/suno/pro/sg?months=9&pay=card');
        $this->get('/find/suno/pro/sg?months=9&pay=card')->assertOk()->assertViewHas('tax', ['mode' => 'SG']);
        $this->get('/find/claude/max-1m/tax-8.875')->assertStatus(301)->assertRedirect('/find/claude/max/tax-8.875');
        $this->get('/find/chatgpt/pro-200-1m/0')->assertStatus(301)->assertRedirect('/find/chatgpt/pro-200/0');
        $this->get('/find/suno/pro-1m/101')->assertNotFound();
        $this->get('/find/suno/unknown-1m')->assertNotFound();
    }

    public function test_only_monthly_periods_omit_the_duration_and_service_actions_stay_reserved(): void
    {
        foreach ([
            'месяц' => 'pro', 'календарный месяц' => 'pro', '1 месяц' => 'pro',
            '3 месяца' => 'pro-3m', '9 месяцев' => 'pro-9m', 'год' => 'pro-1y',
            '12 месяцев' => 'pro-1y', '18 месяцев' => 'pro-18m', '2 года' => 'pro-2y',
        ] as $period => $slug) {
            $this->assertSame($slug, ProductPlan::catalogSlug('Pro ('.$period.')', $period));
        }

        $this->assertSame('kyc-plan', ProductPlan::catalogSlug('KYC', 'месяц'));
        $this->assertSame('account-plan', ProductPlan::catalogSlug('Account', 'месяц'));
    }

    public function test_monthly_and_annual_slugs_keep_the_same_parent_plan_after_editing_the_title(): void
    {
        $suno = Product::where('slug', 'suno')->firstOrFail();
        $monthly = $suno->plans()->where('slug', 'pro')->firstOrFail();
        $monthly->forceFill(['name' => 'Авторский тариф'])->save();
        $yearly = ProductPlan::factory()->for($suno)->create(['name' => 'Pro (год)', 'period' => 'год']);
        $this->assertSame($monthly->plan_id, $yearly->plan_id);
        $this->get('/find/suno/pro')->assertOk()->assertViewHas('selectedPlan', $monthly->id);
        $this->assertSame('Авторский тариф', $monthly->refresh()->name);
        $this->assertSame('pro-1y', $yearly->refresh()->slug);
        $this->assertTrue(MerchantOfferLinks::forShop('boloto')->where(['offer_key' => 'suno-pro', 'plan_id' => $monthly->plan_id])->exists());
        $this->assertSame('pro', $monthly->refresh()->slug);
    }

    public function test_legacy_links_redirect_to_the_published_plan_and_keep_example_parameters(): void
    {
        $plan = ProductPlan::whereName('Pro 200')->firstOrFail();
        $this->get('/find?product=chatgpt&plan='.$plan->id)->assertRedirect('/find/chatgpt/pro-200');
        $this->get('/find?product=chatgpt&tariff=Pro%20200&example=boloto')
            ->assertRedirect('/find/chatgpt/pro-200?example=boloto');
        $this->get('/find?product=claude&example=1')->assertRedirect('/find/claude/max');
        $this->get('/find?product=suno')->assertRedirect('/find/suno');
        $this->get('/find/chatgpt/pro-200?plan=999')->assertOk()->assertViewHas('selectedPlan', $plan->id);
        $this->get('/tools')->assertOk()->assertSee('/find/chatgpt/pro-200?example=boloto');
    }

    public function test_old_example_links_do_not_expose_the_invoice_or_bypass_publication(): void
    {
        $claude = Product::where('slug', 'claude')->firstOrFail();
        $max = $claude->plans()->where('slug', 'max')->firstOrFail();
        ProductPlan::factory()->for($claude)->create(['name' => 'Other', 'price_cents' => 10000]);

        $this->get('/find/claude')->assertOk()->assertSeeText('$100')
            ->assertDontSee('max-5x-1m')->assertDontSeeText('115,96')->assertDontSeeText('Календарный месяц');
        $this->get('/find/claude/max-1m?example=1')->assertRedirect('/find/claude/max');
        $this->get('/find/claude/max-1m/sg?example=1&ref=start')->assertRedirect('/find/claude/max/sg?ref=start');
        $response = $this->get('/find/claude/max')->assertOk()->assertViewHas('selectedPlan', $max->id)
            ->assertDontSee('referenceInvoice')->assertDontSee('totalSgdCents')->assertDontSee('equivalentCents');
        $plans = $response->viewData('products')->firstWhere('slug', 'claude')['plans'];
        $this->assertSame('100.00', $plans->firstWhere('id', $max->id)['amount']);
        $this->assertNull($plans->firstWhere('id', $max->id)['regionalPrices']);
        $this->assertNull($plans->firstWhere('name', 'Other')['regionalPrices']);

        $max->update(['is_published' => false]);
        $this->get('/find/claude/max-5x-1m?example=1')->assertNotFound();
        $this->get('/find/claude/max')->assertNotFound();
    }

    public function test_unpublished_unknown_and_cross_service_plans_do_not_select_another_price(): void
    {
        $plan = ProductPlan::whereName('Pro 200')->firstOrFail();
        $this->get('/find/suno/pro-200')->assertNotFound();
        $this->get('/find?product=suno&plan='.$plan->id)->assertNotFound();
        $this->get('/find/suno/missing')->assertNotFound();
        $this->get('/find/nonexistent')->assertNotFound();
        $plan->update(['is_published' => false]);
        $this->get('/find/chatgpt/pro-200')->assertNotFound();
        $this->get('/find?product=chatgpt&tariff=Pro%20200')->assertNotFound();
        $this->get('/find/chatgpt')->assertOk()->assertSee(url('/find/chatgpt/plus'))
            ->assertDontSee(url('/find/chatgpt/pro-200'));
        $plan->product->update(['is_published' => false]);
        $this->get('/find/chatgpt/plus')->assertNotFound();
        $this->get('/find/chatgpt')->assertNotFound();
    }

    public function test_generated_addresses_are_stable_across_edits_and_unique_within_the_service(): void
    {
        $product = Product::factory()->create(['slug' => 'other']);
        $first = ProductPlan::factory()->for($product)->create(['name' => 'Pro']);
        $second = ProductPlan::factory()->for($product)->create(['name' => 'Pro!']);
        $this->assertSame('pro', $first->slug);
        $this->assertSame('pro-2', $second->slug);
        $first->update(['name' => 'Изменённый Pro', 'price_cents' => 1955]);
        $this->get('/find/other/pro')->assertOk()->assertViewHas('selectedPlan', $first->id);
        $this->get('/find/other/pro-2')->assertOk()->assertViewHas('selectedPlan', $second->id);
    }

    public function test_service_without_plans_custom_search_and_system_routes_still_work(): void
    {
        Product::factory()->create(['slug' => 'no-plans']);
        $this->get('/find/no-plans')->assertOk()->assertViewHas('service', 'no-plans')->assertViewHas('selectedPlan', null);
        $this->get('/find?product=no-plans')->assertRedirect('/find/no-plans');
        $this->get('/find?product=custom&q=Music')->assertOk()->assertViewHas('service', null);
        $this->get('/find?q=Suno')->assertOk();
        $this->get('/up')->assertOk();
        $this->get('/admin')->assertRedirectToRoute('moonshine.login');
        $this->get('/admin/login')->assertOk();
        $this->get('/tools')->assertOk()->assertViewIs('tools');
    }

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
