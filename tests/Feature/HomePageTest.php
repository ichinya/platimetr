<?php

namespace Tests\Feature;

use App\Models\ProductPlan;
use Database\Seeders\Examples\ExamplePlanSeeder;
use Laratesto\Attribute\RefreshDatabase;
use Testo\Assert;
use Testo\Test;
use Tests\TestCase;

#[RefreshDatabase]
class HomePageTest extends TestCase
{
    protected function setUpLaravel(): void
    {
        $this->seed(ExamplePlanSeeder::class);
    }

    #[Test]
    public function test_home_page_identifies_the_site_in_structured_data(): void
    {
        config(['app.url' => 'https://platimetr.ru']);
        $html = (string) $this->withoutVite()->page('/')->assertOk()->getContent();
        $json = str($html)->after('<script type="application/ld+json">')->before('</script>')->toString();

        Assert::same(json_decode($json, true, flags: JSON_THROW_ON_ERROR), [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => config('app.name'),
            'url' => 'https://platimetr.ru/',
        ]);
    }

    #[Test]
    public function test_services_without_published_plans_offer_invoice_based_calculation(): void
    {
        ProductPlan::query()->update(['is_published' => false]);
        $this->withoutVite()->page('/')->assertOk()->assertSeeText('Рассчитать по счёту')->assertDontSeeText('Смотреть тарифы');
    }

    #[Test]
    public function test_visitors_can_search_or_choose_a_subscription_from_the_home_page(): void
    {
        $response = $this->withoutVite()->page('/');

        $response->assertOk()
            ->assertSeeTextInOrder(['Нужная подписка.', 'Понятная цена.', 'Что хотите оплатить?'])
            ->assertSee('action="'.url('/find').'"', false)
            ->assertSee('name="q"', false)
            ->assertSee('href="'.url('/find/suno').'"', false)
            ->assertDontSee(url('/find/suno/pro'))
            ->assertSee('href="'.url('/find/claude').'"', false)
            ->assertSee('href="'.url('/find/chatgpt').'?invoice=1"', false)
            ->assertDontSee('/find?product=');
    }

    #[Test]
    public function test_the_comparison_uses_the_published_max_plan_without_the_example(): void
    {
        $response = $this->withoutVite()->page('/');

        $response->assertSeeTextInOrder([
            'Сравнение карт', 'Claude Max', 'Все варианты',
        ])->assertSee(url('/find/claude/max'))->assertSee('data-amount="100.00"', false)
            ->assertDontSee('example=1')->assertDontSeeText('Исторический пример');

        $response->featuredPlan()->update(['is_published' => false]);
        $this->page('/')->assertDontSee('/find/claude/max');
    }

    #[Test]
    public function test_the_subscription_picker_has_a_way_back_to_the_home_page(): void
    {
        $this->withoutVite()->page('/find/claude/max')
            ->assertOk()
            ->assertSeeText('Подобрать оплату')
            ->assertSee('href="'.url('/').'"', false);
    }

    #[Test]
    public function test_visitors_can_open_the_top_up_and_travel_calculators(): void
    {
        $this->withoutVite()->page('/')
            ->assertSee(url('/tools#topup'))
            ->assertSee(url('/tools#travel'));

        config(['app.url' => 'https://platimetr.ru']);
        $this->page('/tools')
            ->assertOk()
            ->assertSee('<link rel="canonical" href="https://platimetr.ru/tools">', false)
            ->assertSeeText('Калькуляторы')
            ->assertSeeText('Источники данных');
    }
}
