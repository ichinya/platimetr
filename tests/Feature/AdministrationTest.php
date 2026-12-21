<?php

namespace Tests\Feature;

use App\Models\Faq;
use App\Models\Product;
use App\Models\ProductPlan;
use App\Models\Source;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use MoonShine\Laravel\Models\MoonshineUser;
use Tests\TestCase;

class AdministrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_login_is_separate_from_the_public_account(): void
    {
        $this->get('/admin')->assertRedirectToRoute('moonshine.login');
        $this->get('/admin/login')->assertOk()->assertSeeText('Войти');
        $this->actingAs(User::factory()->create(), 'web')
            ->get('/admin/resource/product-resource/product-index-page')
            ->assertRedirectToRoute('moonshine.login');
        $this->post('/admin/resource/faq-resource/crud', ['question' => 'Spam'])->assertRedirectToRoute('moonshine.login');
        $this->assertDatabaseCount('faqs', 0);
    }

    public function test_admin_can_sign_in_and_see_the_catalog_dashboard(): void
    {
        $admin = MoonshineUser::factory()->create(['password' => Hash::make('Example12!admin')]);
        $plan = ProductPlan::factory()->create(['price_cents' => 1355]);

        $this->post('/admin/authenticate', ['username' => $admin->email, 'password' => 'Example12!admin'])->assertRedirect();
        $this->assertAuthenticatedAs($admin, 'moonshine');
        $this->get('/admin')->assertOk()->assertSeeText('Последние изменения тарифов')
            ->assertSeeText($plan->product->name)->assertSeeText('13,55')->assertSeeText('Администраторы');
    }

    public function test_local_https_proxy_keeps_admin_login_and_navigation_on_the_public_host(): void
    {
        $origin = 'https://preview.example.test';
        config(['app.url' => $origin]);
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'untrusted.example.test']);
        $local = 'http://127.0.0.1:18643/admin';

        $this->get($local.'/page/parsers')->assertRedirect($origin.'/admin/login')
            ->assertSessionHas('url.intended', $origin.'/admin/page/parsers');
        $this->get($local.'/login')->assertOk()->assertSee($origin.'/admin/authenticate');

        $admin = MoonshineUser::factory()->create(['password' => Hash::make('Example12!admin')]);
        $this->post($local.'/authenticate', ['username' => $admin->email, 'password' => 'Example12!admin'])
            ->assertRedirect($origin.'/admin/page/parsers');
        $this->get($local)->assertOk()
            ->assertSee($origin.'/admin/page/parsers')
            ->assertSee($origin.'/admin/logout')
            ->assertSee($origin.'/vendor/moonshine/')
            ->assertDontSee('127.0.0.1');
        $this->get($local.'/page/parsers')->assertOk()->assertSee($origin.'/admin/parsers/');
    }

    public function test_direct_admin_requests_do_not_use_the_proxy_origin(): void
    {
        config(['app.url' => 'https://preview.example.test']);
        $this->get('http://127.0.0.1:18643/admin')->assertRedirect('http://127.0.0.1:18643/admin/login');
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])
            ->withHeader('X-Forwarded-Proto', 'https')
            ->get('http://127.0.0.1:18643/admin')->assertRedirect('http://127.0.0.1:18643/admin/login');
    }

    public function test_logout_revokes_remembered_admin_access(): void
    {
        $admin = MoonshineUser::factory()->create(['password' => Hash::make('Example12!admin')]);
        $rememberCookie = Auth::guard('moonshine')->getRecallerName();
        $login = $this->post('/admin/authenticate', [
            'username' => $admin->email, 'password' => 'Example12!admin', 'remember' => true,
        ])->assertRedirect()->assertCookie($rememberCookie);

        $this->withCookie($rememberCookie, $login->getCookie($rememberCookie)->getValue());
        $this->delete('/admin/logout')->assertRedirectToRoute('moonshine.login')
            ->assertCookieExpired($rememberCookie);

        Auth::forgetGuards();
        $this->get('/admin')->assertRedirectToRoute('moonshine.login');
        $this->assertGuest('moonshine');
    }

    public function test_new_administrators_have_hashed_passwords(): void
    {
        $admin = MoonshineUser::factory()->create();
        $password = 'Example-Password-12';

        $this->actingAs($admin, 'moonshine')->postJson('/admin/resource/moon-shine-user-resource/crud', [
            'name' => 'Ольга', 'email' => 'olga@example.test',
            'password' => $password, 'password_confirmation' => $password,
        ])->assertSuccessful();

        $this->assertTrue(Hash::check($password, MoonshineUser::whereEmail('olga@example.test')->firstOrFail()->password));
    }

    public function test_an_administrator_cannot_delete_their_own_account(): void
    {
        $admin = MoonshineUser::factory()->create();
        $this->actingAs($admin, 'moonshine')->deleteJson('/admin/resource/moon-shine-user-resource/crud/'.$admin->id)->assertForbidden();
        $this->assertModelExists($admin);
    }

    public function test_an_administrator_can_remove_another_administrator(): void
    {
        $other = MoonshineUser::factory()->create();

        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine')
            ->deleteJson('/admin/resource/moon-shine-user-resource/crud/'.$other->id)
            ->assertSuccessful();

        $this->assertModelMissing($other);
    }

    public function test_editing_an_administrator_does_not_require_a_new_password(): void
    {
        $other = MoonshineUser::factory()->create();
        $hash = $other->password;

        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine')
            ->putJson('/admin/resource/moon-shine-user-resource/crud/'.$other->id, [
                'name' => 'Мария', 'email' => $other->email, 'password' => '',
            ])->assertSuccessful();

        $this->assertSame('Мария', $other->refresh()->name);
        $this->assertSame($hash, $other->password);
    }

    public function test_admin_can_add_another_plan_with_price_in_cents(): void
    {
        $product = Product::factory()->create();
        $source = Source::factory()->create();
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine')->postJson('/admin/resource/product-plan-resource/crud', [
            'product_id' => $product->id, 'name' => 'Plus', 'period' => 'месяц', 'source_id' => $source->id,
            'price_usd' => '9,05', 'verified_on' => '2025-01-03', 'is_published' => 1,
        ])->assertSuccessful();

        $this->assertDatabaseHas('plan_terms', [
            'name' => 'Plus', 'product_id' => $product->id, 'source_id' => $source->id, 'price_cents' => 905, 'is_published' => true,
        ]);
    }

    public function test_invalid_and_unsourced_prices_are_rejected(): void
    {
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine')->postJson('/admin/resource/product-plan-resource/crud', [
            'name' => 'Plus', 'period' => 'месяц', 'product_id' => 123, 'price_usd' => '9.999',
            'verified_on' => now()->addDay()->toDateString(),
        ])->assertUnprocessable()->assertJsonValidationErrors(['product_id', 'source_id', 'price_usd', 'verified_on'])
            ->assertJsonPath('errors.price_usd.0', 'Введите цену от 0,01 до 999 999,99 USD или оставьте поле пустым.');
        $this->assertDatabaseCount('product_plans', 0);
    }

    public function test_an_editor_can_remove_an_outdated_price_without_deleting_the_plan(): void
    {
        $plan = ProductPlan::factory()->create(['verified_on' => '2025-01-03']);

        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine')
            ->putJson('/admin/resource/product-plan-resource/crud/'.$plan->id, [
                'name' => $plan->name, 'product_id' => $plan->product_id, 'source_id' => $plan->source_id,
                'price_usd' => '', 'period' => $plan->period, 'verified_on' => '', 'is_published' => 1,
            ])->assertSuccessful();

        $this->assertNull($plan->refresh()->price_cents);
        $this->assertNull($plan->verified_on);
        $this->assertTrue($plan->is_published);
    }

    public function test_source_query_parameters_are_preserved(): void
    {
        $address = 'https://example.test/pricing?plan=pro&lang=ru';
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine')->postJson('/admin/resource/source-resource/crud', [
            'name' => 'А & Б', 'url' => $address,
        ])->assertSuccessful();

        $this->assertDatabaseHas('sources', ['name' => 'А & Б', 'url' => $address]);
    }

    public function test_source_url_must_be_http_or_https(): void
    {
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine')->postJson('/admin/resource/source-resource/crud', [
            'name' => 'Сайт', 'url' => 'javascript:alert(1)',
        ])->assertUnprocessable()->assertJsonValidationErrors('url');
        $this->assertDatabaseCount('sources', 0);
    }

    public function test_sources_in_use_cannot_be_deleted(): void
    {
        $plan = ProductPlan::factory()->create();
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine')
            ->deleteJson('/admin/resource/source-resource/crud/'.$plan->source_id)->assertForbidden();
        $this->assertModelExists($plan->source);
    }

    public function test_admin_cannot_delete_a_merchant_source_or_service_linked_only_to_an_offer(): void
    {
        $this->artisan('parsers:refresh --manual')->assertSuccessful();
        $source = Source::where('name', 'Каталог · Болото')->firstOrFail();
        $product = Product::where('slug', 'gemini')->firstOrFail();
        $this->assertSame(0, $product->plans()->count());
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine')
            ->deleteJson('/admin/resource/source-resource/crud/'.$source->id)->assertForbidden();
        $this->deleteJson('/admin/resource/product-resource/crud/'.$product->id)->assertForbidden();
        $this->assertModelExists($source);
        $this->assertModelExists($product);
    }

    public function test_a_subscription_in_use_cannot_be_deleted(): void
    {
        $plan = ProductPlan::factory()->create();
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine')
            ->deleteJson('/admin/resource/product-resource/crud/'.$plan->product_id)->assertForbidden();
        $this->assertModelExists($plan->product);
    }

    public function test_admin_can_publish_an_answer_on_the_home_page(): void
    {
        $faq = Faq::factory()->create(['is_published' => false]);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine')->putJson('/admin/resource/faq-resource/crud/'.$faq->id, [
            'question' => 'Где данные?', 'answer' => 'На сайте A & B <пример>', 'sort_order' => 10, 'is_published' => 1,
        ])->assertSuccessful();
        $this->assertSame('На сайте A & B <пример>', $faq->fresh()->answer);
        $this->withoutVite()->get('/')->assertSeeTextInOrder(['Где данные?', 'На сайте A & B <пример>'])
            ->assertDontSee('<пример>', false);
    }
}
