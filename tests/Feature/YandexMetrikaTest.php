<?php

namespace Tests\Feature;

use Laratesto\Attribute\RefreshDatabase;
use Testo\Test;
use Tests\TestCase;

#[RefreshDatabase]
class YandexMetrikaTest extends TestCase
{
    #[Test]
    public function test_public_pages_load_the_configured_counter(): void
    {
        config(['services.yandex_metrika.id' => '115509479']);

        $this->withoutVite()->page('/tools')
            ->assertOk()
            ->assertSee('https://mc.yandex.ru/metrika/tag.js?id=115509479', false)
            ->assertSee("ym(115509479, 'init'", false)
            ->assertSee('trackLinks:true', false)
            ->assertSee('https://mc.yandex.ru/watch/115509479', false)
            ->assertSee("ym(115509479, 'reachGoal', 'partner_click'", false)
            ->assertHeaderContains('Content-Security-Policy', "frame-ancestors 'self' webvisor.com")
            ->assertHeaderContains('Content-Security-Policy', ' metrika.yandex.ru ');
    }

    #[Test]
    public function test_the_counter_is_absent_without_a_configured_id(): void
    {
        config(['services.yandex_metrika.id' => null]);

        $this->withoutVite()->page('/tools')
            ->assertOk()
            ->assertDontSee('mc.yandex.ru')
            ->assertHeaderMissing('Content-Security-Policy');
    }
}
