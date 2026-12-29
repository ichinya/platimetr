<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Cards\CardSynchronizer;
use App\Domains\Pricing\PriceHistory;
use App\Parsers\Cards\Altyn;
use App\Parsers\Cards\Zarub;
use App\Parsers\ParserRunner;
use Database\Seeders\CardSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laratesto\Attribute\RefreshDatabase;
use MoonShine\Laravel\Models\MoonshineUser;
use Testo\Assert;
use Testo\Test;
use Tests\TestCase;

#[RefreshDatabase]
class CardDomainTest extends TestCase
{
    #[Test]
    public function test_admin_can_manage_all_card_plans_but_cannot_replace_automatic_rates(): void
    {
        $this->seed(CardSeeder::class);
        Http::fakeSequence(Zarub::SOURCE)->pushFile(__DIR__.'/../Fixtures/zarub-tariffs.html');
        Http::fakeSequence(Zarub::REFERENCE)->pushFile(__DIR__.'/../Fixtures/zarub-virtual.html');
        Http::fakeSequence(Zarub::PHYSICAL)->pushFile(__DIR__.'/../Fixtures/zarub-physical.html');
        Assert::same(app(ParserRunner::class)->check(app(Zarub::class), 'schedule')['status'], 'baseline');
        $url = '/admin/page/card-plans';
        $this->page($url)->assertRedirect(route('moonshine.login'));
        $this->post('/admin/card-plans/1')->assertRedirect(route('moonshine.login'));
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $page = $this->page($url)->assertOk()->assertSeeText('Тарифы карт')->assertSeeText('Kartli')->assertSeeText('Пипл')
            ->assertSeeText('Алтын')->assertSeeText('Zarub')->assertDontSee('name="issueRub"', false)
            ->assertDontSee('name="monthlyLimitUsd"', false);
        Assert::same(substr_count((string) $page->getContent(), 'name="rate"'), 4);
        foreach (['altyn', 'zarub'] as $slug) {
            $id = DB::table('card_plans')->where('slug', $slug)->soleValue('id');
            $action = route('card-plans.update', $id);
            $page->assertSee('action="'.$action.'"', false);
            $this->post($action, ['name' => 'Новый тариф', 'is_published' => 0, 'rate' => '12.34'])->assertRedirect();
            $this->assertDatabaseMissing('exchange_rates', ['card_plan_id' => $id, 'kind' => 'card']);
        }
        app(CardSynchronizer::class)->sync();
        foreach (['altyn', 'zarub'] as $slug) {
            $this->assertDatabaseHas('card_plans', ['slug' => $slug, 'name' => 'Новый тариф', 'is_published' => false]);
        }
        $this->post('/admin/card-plans/999999', ['name' => 'Карта', 'is_published' => 1])->assertNotFound();
    }

    #[Test]
    public function test_admin_can_update_the_rate_but_not_fees_or_limits_even_before_the_first_sync(): void
    {
        $this->withoutVite();
        $this->seed(CardSeeder::class);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $id = DB::table('card_plans')->where('slug', 'kartli-basic')->soleValue('id');
        $action = route('card-plans.update', $id);
        $data = ['name' => 'Новые условия', 'is_published' => '1'];
        $checked = DB::table('card_plans')->where('id', $id)->value('checked_at');
        $this->post($action, $data + ['rate' => '0'])->assertSessionHasErrors('rate');
        $this->assertDatabaseMissing('card_plans', ['name' => 'Новые условия']);
        $update = $data + [
            'rate' => '92.3456', 'issueRub' => '199.99', 'monthlyUsd' => '0', 'purchasePercent' => '1.05',
            'paymentLimitUsd' => '100', 'dailyLimitUsd' => '250', 'monthlyLimitUsd' => '600',
        ];
        Carbon::setTestNow('2026-12-29 12:34:56');
        $this->post($action, $update)->assertRedirect('/admin/page/card-plans');
        $this->page('/admin/page/card-plans')->assertOk()->assertSeeText('Изменения сохранены.')->assertSee('92.3456');
        $this->post($action, $update)->assertRedirect();
        app(CardSynchronizer::class)->sync();
        Assert::same(DB::table('card_fees')->where(['card_plan_id' => $id, 'operation' => 'issue'])->count(), 1);
        Assert::same(DB::table('card_plans')->where('id', $id)->value('checked_at'), $checked);
        Assert::same(DB::table('exchange_rates')->where('card_plan_id', $id)->count(), 2);
        foreach (['/', '/find', '/tools'] as $path) {
            $card = collect($this->page($path)->assertOk()->cardPlans())->sole('id', 'kartli-basic');
            Assert::same($card['issueRub'], 990.0);
            Assert::same($card['monthlyUsd'], 1.0);
            Assert::same($card['rate'], 92.3456);
            Assert::same($card['rateLabel'], '29.12.2026');
            Assert::same($card['purchasePercent'], 0.0);
            Assert::same($card['purchaseFeeUsd'], 0.25);
            Assert::null($card['paymentLimitUsd']);
            Assert::null($card['dailyLimitUsd']);
            Assert::same($card['monthlyLimitUsd'], 10_000.0);
        }
        $this->page('/cards/kartli')->assertOk()->assertSeeText('92,3456 ₽/$')->assertDontSeeText('Пример · октябрь 2026')
            ->assertSeeText('Новые условия · 29.12.2026')->assertDontSee('12:34:56')->assertSeeText('990 ₽')
            ->assertSeeText('0,25 $')->assertSeeText('до 10 000 $');
        $this->post($action, ['is_published' => '0'] + $data)->assertRedirect();
        $this->page('/cards/kartli')->assertOk()->assertDontSeeText('Новые условия');
        $this->page('/admin/page/card-plans')->assertOk()->assertSeeText('Новые условия');
    }

    #[Test]
    public function test_stored_legacy_discounts_are_excluded_from_calculators(): void
    {
        $this->withoutVite();
        $this->seed(CardSeeder::class);
        $plan = DB::table('card_plans')->where('slug', 'altyn');
        $options = (string) $plan->value('options');
        Assert::string($options)->notContains('promo');
        $plan->update(['options->promoCode' => 'OLD_CODE', 'options->promoIssueRub' => 100]);

        foreach (['/find', '/tools'] as $path) {
            $this->page($path)->assertOk()->assertDontSee('promoIssueRub')->assertDontSee('OLD_CODE');
        }
    }

    #[Test]
    public function test_card_page_and_all_calculators_use_the_same_current_database_values(): void
    {
        $this->withoutVite();
        $this->seed(CardSeeder::class);
        /** @var object{id:int,source_id:int,provider_id:int} $basic */
        $basic = DB::table('card_plans')->where('slug', 'kartli-basic')->sole();
        /** @var array<string,mixed> $profile */
        $profile = json_decode((string) DB::table('card_providers')->where('id', $basic->provider_id)->value('profile'), true, flags: JSON_THROW_ON_ERROR);
        $profile['description'] = 'Новые условия Kartli';
        DB::table('card_providers')->where('id', $basic->provider_id)->update(['profile' => json_encode($profile, JSON_THROW_ON_ERROR)]);
        DB::table('card_plans')->where('id', $basic->id)->update(['name' => 'Базовая', 'validity_months' => 28]);
        DB::table('exchange_rates')->where('card_plan_id', $basic->id)->update(['rub_ten_thousandths' => 923_400]);
        DB::table('card_limits')->where('card_plan_id', $basic->id)->where('operation', 'topup')->update(['minimum_minor' => 180_000]);
        app(PriceHistory::class)->record('card_fees', [
            'card_plan_id' => $basic->id, 'operation' => 'issue', 'method' => '*', 'condition_code' => 'standard', 'currency' => 'RUB',
        ], ['fixed_minor' => 134_550, 'fee_bps' => 0, 'minimum_fee_minor' => null, 'source_id' => $basic->source_id]);

        app(CardSynchronizer::class)->sync();
        $this->page('/cards/kartli')->assertOk()->assertSeeText('Новые условия Kartli')
            ->assertSeeText('Базовая')->assertSeeText('1 345,50 ₽')->assertSeeText('92,34 ₽/$')
            ->assertSeeText('28 месяцев')->assertSeeText('СБП от 1 800 ₽');
        $this->page('/cards')->assertOk()->assertSeeText('1 345,50 ₽');
        foreach (['/', '/find', '/tools'] as $path) {
            $response = $this->page($path)->assertOk()->assertSee('data-card-plans=', false);
            $plan = collect($response->cardPlans())->sole('id', 'kartli-basic');
            Assert::same($plan['plan'], 'Базовая');
            Assert::same($plan['issueRub'], 1345.5);
            Assert::same($plan['rate'], 92.34);
            Assert::same($plan['minFundingRub'], 1800.0);
            Assert::same($plan['lifeMonths'], 28);
        }
    }

    #[Test]
    public function test_hidden_providers_and_plans_stay_hidden_after_initialization_and_sync(): void
    {
        $this->withoutVite();
        $this->seed(CardSeeder::class);
        DB::table('card_providers')->where('slug', 'zarub')->update(['is_published' => false]);
        Http::fakeSequence(Zarub::SOURCE)->pushFile(__DIR__.'/../Fixtures/zarub-tariffs.html');
        Http::fakeSequence(Zarub::REFERENCE)->pushFile(__DIR__.'/../Fixtures/zarub-virtual.html');
        Http::fakeSequence(Zarub::PHYSICAL)->pushFile(__DIR__.'/../Fixtures/zarub-physical.html');
        Assert::same(app(ParserRunner::class)->check(app(Zarub::class), 'schedule')['status'], 'baseline');
        $this->assertDatabaseHas('card_plans', ['slug' => 'zarub', 'is_published' => true]);
        DB::table('card_plans')->whereIn('slug', ['kartli-travel', 'pipl'])->update(['is_published' => false]);
        $this->seed(CardSeeder::class);

        $this->page('/cards/zarub')->assertNotFound();
        $this->page('/cards/pipl')->assertNotFound();
        $this->page('/cards/kartli')->assertOk()->assertDontSeeText('Для путешествий')->assertSeeText('Premium');
        $this->page('/cards')->assertDontSee(route('cards.show', 'zarub'))->assertDontSee(route('cards.show', 'pipl'));
        $plans = $this->page('/tools')->assertOk()->cardPlans();
        Assert::same(array_column($plans, 'id'), ['altyn', 'kartli-basic', 'kartli-premium']);
    }

    #[Test]
    public function test_catalog_shows_only_the_last_rate_and_does_not_treat_missing_issue_fees_as_free(): void
    {
        $this->withoutVite();
        $this->seed(CardSeeder::class);
        $basic = DB::table('card_plans')->where('slug', 'kartli-basic')->sole();
        $quote = (array) DB::table('exchange_rates')->where('card_plan_id', $basic->id)->sole();
        unset($quote['id'], $quote['plan_key']);
        foreach (['2026-12-19' => 936_500, '2026-11-14' => 990_000] as $day => $units) {
            DB::table('exchange_rates')->insert([
                'effective_at' => $day, 'rub_ten_thousandths' => $units,
            ] + $quote);
        }
        DB::table('card_fees')->where(['card_plan_id' => $basic->id, 'operation' => 'issue'])
            ->update(['closed_at' => DB::raw('observed_at')]);

        $this->page('/cards/kartli')->assertOk()->assertSeeText('93,65 ₽/$')->assertSeeText('Нет данных');
        $plans = collect($this->page('/find')->assertOk()->cardPlans())->keyBy('id');
        Assert::same($plans['kartli-basic']['rate'], 93.65);
        Assert::null($plans['kartli-basic']['issueRub']);
        Assert::null($plans['kartli-basic']['issueUsd']);
        Assert::true($plans['kartli-basic']['featured']);
        Assert::false($plans['kartli-travel']['featured']);
        Assert::false($plans['pipl']['compareSubscriptions']);
        DB::table('card_providers')->update(['is_published' => false]);
        $this->page('/cards')->assertOk()->assertSeeText('Пока нет опубликованных карт.');
        $this->page('/tools')->assertOk()->assertViewHas('cardPlans', []);
    }

    #[Test]
    public function test_published_altyn_terms_survive_log_cleanup_and_use_the_current_fee(): void
    {
        $this->withoutVite();
        foreach ([Altyn::SOURCE, Altyn::SECONDARY_SOURCE] as $url) {
            Http::fakeSequence($url)->pushFile(__DIR__.'/../Fixtures/altyn-card.html');
        }
        foreach ([Altyn::REFERENCE, Altyn::SECONDARY_REFERENCE] as $url) {
            Http::fakeSequence($url)->pushFile(__DIR__.'/../Fixtures/altyn-faq.html');
        }
        Http::fakeSequence(Altyn::ARTICLE)->pushFile(__DIR__.'/../Fixtures/altyn-limits.html');
        $result = app(ParserRunner::class)->check(app(Altyn::class), 'schedule');
        Assert::same($result['status'], 'baseline');
        DB::table('parser_runs')->delete();
        $id = DB::table('card_plans')->where('slug', 'altyn')->soleValue('id');
        DB::table('card_fees')->where(['card_plan_id' => $id, 'operation' => 'issue'])->update(['fixed_minor' => 307_500]);

        $this->page('/cards/altyn')->assertOk()->assertSeeText('3 075 ₽')->assertSeeText('Лакоба, 35')
            ->assertSeeText('СБП · Банковские реквизиты · Стейблкоины');
        $response = $this->page('/find')->assertOk();
        Assert::same($response->altynCard()['terms']['issue']['kopecks'], 307_500);
        /** @var array{availableForCalculator:bool,paymentLimitUsd:int,dailyLimitUsd:float,issueRub:float,taxExemptions:array<string,string>,notes:list<string>} $card */
        $card = collect($response->cardPlans())->sole('id', 'altyn');
        Assert::true($card['availableForCalculator']);
        Assert::same($card['paymentLimitUsd'], 16_000);
        Assert::same($card['dailyLimitUsd'], 200_000.0);
        Assert::same($card['issueRub'], 3075.0);
        Assert::same($card['taxExemptions']['suno'], 'Suno через Алтын — без налога');
        Assert::true(str_contains(implode(' ', $card['notes']), 'меньший лимит'));
        Http::assertSentCount(5);
    }
}
