<?php

namespace Tests\Feature;

use App\Models\Faq;
use App\Models\Product;
use App\Models\ProductPlan;
use App\Models\Source;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laratesto\Attribute\RefreshDatabase;
use MoonShine\Laravel\Models\MoonshineUser;
use Testo\Assert;
use Testo\Test;
use Tests\TestCase;

#[RefreshDatabase]
class AdministrationTest extends TestCase
{
    #[Test]
    public function test_admin_login_is_separate_from_the_public_account(): void
    {
        $this->page('/admin')->assertRedirect(route('moonshine.login'));
        $this->page('/admin/login')->assertOk()->assertSeeText('Войти');
        $this->actingAs(User::factory()->create(), 'web')
            ->get('/admin/resource/product-resource/product-index-page')
            ->assertRedirect(route('moonshine.login'));
        $this->post('/admin/resource/faq-resource/crud', ['question' => 'Spam'])->assertRedirect(route('moonshine.login'));
        $this->assertDatabaseCount('faqs', 0);
    }

    #[Test]
    public function test_admin_can_sign_in_and_see_the_catalog_dashboard(): void
    {
        $password = Str::password();
        $admin = MoonshineUser::factory()->create(['password' => Hash::make($password)]);
        $plan = ProductPlan::factory()->create(['price_cents' => 1355]);

        $this->post('/admin/authenticate', ['username' => $admin->email, 'password' => $password])->assertRedirect();
        $this->assertAuthenticatedAs($admin, 'moonshine');
        $this->page('/admin')->assertOk()->assertSeeText('Последние изменения тарифов')
            ->assertSeeText($plan->product->name)->assertSeeText('13,55')->assertSeeText('Администраторы');
    }

    #[Test]
    public function test_local_https_proxy_keeps_admin_login_and_navigation_on_the_public_host(): void
    {
        $origin = 'https://preview.example.test';
        config(['app.url' => $origin]);
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'untrusted.example.test']);
        $local = 'http://127.0.0.1:18643/admin';

        $this->page($local.'/page/parsers')->assertRedirect($origin.'/admin/login')
            ->assertSessionHas('url.intended', $origin.'/admin/page/parsers');
        $this->page($local.'/login')->assertOk()->assertSee($origin.'/admin/authenticate');

        $password = Str::password();
        $admin = MoonshineUser::factory()->create(['password' => Hash::make($password)]);
        $this->post($local.'/authenticate', ['username' => $admin->email, 'password' => $password])
            ->assertRedirect($origin.'/admin/page/parsers');
        $this->page($local)->assertOk()
            ->assertSee($origin.'/admin/page/parsers')
            ->assertSee($origin.'/admin/logout')
            ->assertSee($origin.'/vendor/moonshine/')
            ->assertDontSee('127.0.0.1');
        $this->page($local.'/page/parsers')->assertOk()->assertSee($origin.'/admin/parsers/');
    }

    #[Test]
    public function test_direct_admin_requests_do_not_use_the_proxy_origin(): void
    {
        config(['app.url' => 'https://preview.example.test']);
        $this->page('http://127.0.0.1:18643/admin')->assertRedirect('http://127.0.0.1:18643/admin/login');
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])
            ->withHeader('X-Forwarded-Proto', 'https')
            ->get('http://127.0.0.1:18643/admin')->assertRedirect('http://127.0.0.1:18643/admin/login');
    }

    #[Test]
    public function test_logout_revokes_remembered_admin_access(): void
    {
        $password = Str::password();
        $admin = MoonshineUser::factory()->create(['password' => Hash::make($password)]);
        /** @var SessionGuard $guard */
        $guard = Auth::guard('moonshine');
        $rememberCookie = $guard->getRecallerName();
        $login = $this->post('/admin/authenticate', [
            'username' => $admin->email, 'password' => $password, 'remember' => true,
        ])->assertRedirect()->assertCookie($rememberCookie);

        $this->withCookie($rememberCookie, TestResponse::fromBaseResponse($login->response())->getCookie($rememberCookie)?->getValue() ?? throw new \LogicException('Missing remember cookie'));
        $logout = $this->delete('/admin/logout')->assertRedirect(route('moonshine.login'));
        TestResponse::fromBaseResponse($logout->response())->assertCookieExpired($rememberCookie);

        Auth::forgetGuards();
        $this->page('/admin')->assertRedirect(route('moonshine.login'));
        $this->assertGuest('moonshine');
    }

    #[Test]
    public function test_new_administrators_have_hashed_passwords(): void
    {
        $admin = MoonshineUser::factory()->create();
        $password = Str::password();

        $this->actingAs($admin, 'moonshine')->postJson('/admin/resource/moon-shine-user-resource/crud', [
            'name' => 'Ольга', 'email' => 'olga@example.test',
            'password' => $password, 'password_confirmation' => $password,
        ])->assertCreated();

        Assert::true(Hash::check($password, MoonshineUser::query()->where('email', 'olga@example.test')->firstOrFail()->password));
    }

    #[Test]
    public function test_an_administrator_cannot_delete_their_own_account(): void
    {
        $admin = MoonshineUser::factory()->create();
        $this->actingAs($admin, 'moonshine')->deleteJson('/admin/resource/moon-shine-user-resource/crud/'.$admin->id)->assertForbidden();
        $this->assertModelExists($admin);
    }

    #[Test]
    public function test_an_administrator_can_remove_another_administrator(): void
    {
        $other = MoonshineUser::factory()->create();

        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine')
            ->deleteJson('/admin/resource/moon-shine-user-resource/crud/'.$other->id)
            ->assertOk();

        Assert::null($other->fresh());
    }

    #[Test]
    public function test_editing_an_administrator_does_not_require_a_new_password(): void
    {
        $other = MoonshineUser::factory()->create();
        $hash = $other->password;

        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine')
            ->putJson('/admin/resource/moon-shine-user-resource/crud/'.$other->id, [
                'name' => 'Мария', 'email' => $other->email, 'password' => '',
            ])->assertOk();

        Assert::same($other->refresh()->name, 'Мария');
        Assert::same($other->password, $hash);
    }

    #[Test]
    public function test_admin_can_add_another_plan_with_price_in_cents(): void
    {
        $product = Product::factory()->create();
        $source = Source::factory()->create();
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine')->postJson('/admin/resource/product-plan-resource/crud', [
            'product_id' => $product->id, 'name' => 'Plus', 'period' => 'месяц', 'source_id' => $source->id,
            'price_usd' => '9,05', 'verified_on' => '2025-01-03', 'is_published' => 1,
        ])->assertCreated();

        $this->assertDatabaseHas('plan_terms', [
            'name' => 'Plus', 'product_id' => $product->id, 'source_id' => $source->id, 'is_published' => true,
        ]);
        Assert::same($product->plans()->sole()->price_cents, 905);
    }

    #[Test]
    public function test_admin_can_create_a_free_plan_and_switch_between_free_and_paid_prices(): void
    {
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $product = Product::factory()->create();
        $form = [
            'product_id' => $product->id, 'name' => 'Starter', 'period' => 'месяц',
            'source_id' => Source::factory()->create()->id, 'is_published' => 1,
        ];
        $endpoint = '/admin/resource/product-plan-resource/crud';

        $this->postJson($endpoint, $form + ['price_usd' => '0'])->assertCreated();
        $plan = $product->plans()->sole();
        Assert::same($plan->price_type, 'free');
        Assert::same($plan->months, 0);

        $this->putJson($endpoint.'/'.$plan->id, $form + ['price_usd' => '0,01'])->assertOk();
        Assert::same($plan->refresh()->price_cents, 1);
        Assert::same($plan->months, 1);

        $this->putJson($endpoint.'/'.$plan->id, $form + ['price_usd' => '0.00'])->assertOk();
        Assert::same($plan->refresh()->price_type, 'free');
        Assert::same($plan->months, 0);
    }

    #[Test]
    public function test_invalid_and_unsourced_prices_are_rejected(): void
    {
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine')->postJson('/admin/resource/product-plan-resource/crud', [
            'name' => 'Plus', 'period' => 'месяц', 'product_id' => 123, 'price_usd' => '9.999',
            'verified_on' => now()->addDay()->toDateString(),
        ])->assertUnprocessable()->assertJsonValidationErrors(['product_id', 'source_id', 'price_usd', 'verified_on'])
            ->assertJsonPath('errors.price_usd.0', 'Введите цену от 0 до 999 999,99 USD или оставьте поле пустым.');
        $this->assertDatabaseCount('product_plans', 0);
    }

    #[Test]
    public function test_an_editor_can_remove_an_outdated_price_without_deleting_the_plan(): void
    {
        $plan = ProductPlan::factory()->create(['verified_on' => '2025-01-03']);
        $plan->regional_prices = ['EUR' => 900];
        $plan->save();

        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine')
            ->putJson('/admin/resource/product-plan-resource/crud/'.$plan->id, [
                'name' => $plan->name, 'product_id' => $plan->product_id, 'source_id' => $plan->source_id,
                'price_usd' => '', 'period' => $plan->period, 'verified_on' => '', 'is_published' => 1,
            ])->assertOk();

        Assert::null($plan->refresh()->price_cents);
        Assert::null($plan->regional_prices);
        $this->assertDatabaseMissing('plan_prices', ['term_id' => $plan->id, 'currency' => 'EUR', 'closed_at' => null]);
        Assert::null($plan->verified_on);
        Assert::true($plan->is_published);
    }

    #[Test]
    public function test_source_query_parameters_are_preserved(): void
    {
        $address = 'https://example.test/pricing?plan=pro&lang=ru';
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine')->postJson('/admin/resource/source-resource/crud', [
            'name' => 'А & Б', 'url' => $address,
        ])->assertCreated();

        $this->assertDatabaseHas('sources', ['name' => 'А & Б', 'url' => $address]);
    }

    #[Test]
    public function test_source_url_must_be_http_or_https(): void
    {
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine')->postJson('/admin/resource/source-resource/crud', [
            'name' => 'Сайт', 'url' => 'javascript:alert(1)',
        ])->assertUnprocessable()->assertJsonValidationErrors('url');
        $this->assertDatabaseCount('sources', 0);
    }

    #[Test]
    public function test_sources_in_use_cannot_be_deleted(): void
    {
        $plan = ProductPlan::factory()->create();
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine')
            ->deleteJson('/admin/resource/source-resource/crud/'.$plan->source_id)->assertForbidden();
        $this->assertModelExists($plan->source);
    }

    #[Test]
    public function test_admin_cannot_delete_a_merchant_source_or_service_linked_only_to_an_offer(): void
    {
        $this->artisan('parsers:refresh', ['--manual' => true])->assertSuccessful();
        $source = Source::query()->where('name', 'Каталог · Болото')->firstOrFail();
        $product = Product::query()->where('slug', 'gemini')->firstOrFail();
        Assert::same($product->plans()->count(), 0);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine')
            ->deleteJson('/admin/resource/source-resource/crud/'.$source->id)->assertForbidden();
        $this->deleteJson('/admin/resource/product-resource/crud/'.$product->id)->assertForbidden();
        $this->assertModelExists($source);
        $this->assertModelExists($product);
    }

    #[Test]
    public function test_a_subscription_in_use_cannot_be_deleted(): void
    {
        $plan = ProductPlan::factory()->create();
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine')
            ->deleteJson('/admin/resource/product-resource/crud/'.$plan->product_id)->assertForbidden();
        $this->assertModelExists($plan->product);
    }

    #[Test]
    public function test_admin_can_publish_an_answer_on_the_home_page(): void
    {
        $faq = Faq::factory()->create(['is_published' => false]);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine')->putJson('/admin/resource/faq-resource/crud/'.$faq->id, [
            'question' => 'Где данные?', 'answer' => 'На сайте A & B <пример>', 'sort_order' => 10, 'is_published' => 1,
        ])->assertOk();
        Assert::same($faq->fresh()?->answer, 'На сайте A & B <пример>');
        $this->withoutVite()->page('/')->assertSeeTextInOrder(['Где данные?', 'На сайте A & B <пример>'])
            ->assertDontSee('<пример>', false);
    }
}
