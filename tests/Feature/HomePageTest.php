<?php

namespace Tests\Feature;

use Database\Seeders\Examples\ExamplePlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ExamplePlanSeeder::class);
    }

    public function test_visitors_can_search_or_choose_a_subscription_from_the_home_page(): void
    {
        $response = $this->withoutVite()->get('/');

        $response->assertOk()
            ->assertSeeTextInOrder(['Нужная подписка.', 'Понятная цена.', 'Что хотите оплатить?'])
            ->assertSee('action="'.url('/find').'"', false)
            ->assertSee('name="q"', false)
            ->assertSee('href="'.url('/find/suno').'"', false)
            ->assertDontSee(url('/find/suno/pro'))
            ->assertSee('href="'.url('/find/claude').'"', false)
            ->assertSee('href="'.url('/find/chatgpt').'"', false)
            ->assertDontSee('/find?product=');
    }

    public function test_the_comparison_uses_the_published_max_plan_without_the_example(): void
    {
        $response = $this->withoutVite()->get('/');

        $response->assertSeeTextInOrder([
            'Сравнение карт', 'Claude Max', 'Все варианты',
        ])->assertSee(url('/find/claude/max'))->assertSee('data-amount="100.00"', false)
            ->assertDontSee('example=1')->assertDontSeeText('Исторический пример');

        $response->viewData('featuredPlan')->update(['is_published' => false]);
        $this->get('/')->assertDontSee('/find/claude/max');
    }

    public function test_the_subscription_picker_has_a_way_back_to_the_home_page(): void
    {
        $this->withoutVite()->get('/find/claude/max')
            ->assertOk()
            ->assertSeeText('Подобрать оплату')
            ->assertSee('href="'.url('/').'"', false);
    }

    public function test_visitors_can_open_the_top_up_and_travel_calculators(): void
    {
        $this->withoutVite()->get('/')
            ->assertSee(url('/tools#topup'))
            ->assertSee(url('/tools#travel'));

        $this->get('/tools')
            ->assertOk()
            ->assertSeeText('Калькуляторы')
            ->assertSeeText('Источники данных');
    }
}
