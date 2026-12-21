<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Cards\CardSynchronizer;
use App\Domains\Pricing\PriceHistory;
use App\Parsers\Cards\AltynCardTerms;
use App\Parsers\ParserRunner;
use Database\Seeders\CardSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CardDomainTest extends TestCase
{
    use RefreshDatabase;

    public function test_card_page_and_all_calculators_use_the_same_current_database_values(): void
    {
        $this->withoutVite();
        $this->seed(CardSeeder::class);
        $basic = DB::table('card_plans')->where('slug', 'kartli-basic')->sole();
        $profile = json_decode(DB::table('card_providers')->where('id', $basic->provider_id)->value('profile'), true, flags: JSON_THROW_ON_ERROR);
        $profile['description'] = 'Новые условия Kartli';
        DB::table('card_providers')->where('id', $basic->provider_id)->update(['profile' => json_encode($profile, JSON_THROW_ON_ERROR)]);
        DB::table('card_plans')->where('id', $basic->id)->update(['name' => 'Базовая', 'validity_months' => 28]);
        DB::table('exchange_rates')->where('card_plan_id', $basic->id)->update(['rub_ten_thousandths' => 923400]);
        DB::table('card_limits')->where('card_plan_id', $basic->id)->where('operation', 'topup')->update(['minimum_minor' => 180000]);
        app(PriceHistory::class)->record('card_fees', [
            'card_plan_id' => $basic->id, 'operation' => 'issue', 'method' => '*', 'condition_code' => 'standard', 'currency' => 'RUB',
        ], ['fixed_minor' => 134550, 'fee_bps' => 0, 'minimum_fee_minor' => null, 'source_id' => $basic->source_id]);

        app(CardSynchronizer::class)->sync();
        $this->get('/cards/kartli')->assertOk()->assertSeeText('Новые условия Kartli')
            ->assertSeeText('Базовая')->assertSeeText('1 345,50 ₽')->assertSeeText('92,34 ₽/$')
            ->assertSeeText('28 месяцев')->assertSeeText('СБП от 1 800 ₽');
        $this->get('/cards')->assertOk()->assertSeeText('1 345,50 ₽');
        foreach (['/', '/find', '/tools'] as $path) {
            $response = $this->get($path)->assertOk()->assertSee('data-card-plans=', false);
            $plan = collect($response->viewData('cardPlans'))->sole('id', 'kartli-basic');
            $this->assertSame('Базовая', $plan['plan']);
            $this->assertSame(1345.5, $plan['issueRub']);
            $this->assertSame(92.34, $plan['rate']);
            $this->assertSame(1800.0, $plan['minFundingRub']);
            $this->assertSame(28, $plan['lifeMonths']);
        }
    }

    public function test_hidden_providers_and_plans_stay_hidden_after_initialization_and_sync(): void
    {
        $this->withoutVite();
        $this->seed(CardSeeder::class);
        DB::table('card_providers')->where('slug', 'zarub')->update(['is_published' => false]);
        DB::table('card_plans')->whereIn('slug', ['kartli-travel', 'pipl'])->update(['is_published' => false]);
        $this->seed(CardSeeder::class);

        $this->get('/cards/zarub')->assertNotFound();
        $this->get('/cards/pipl')->assertNotFound();
        $this->get('/cards/kartli')->assertOk()->assertDontSeeText('Для путешествий')->assertSeeText('Premium');
        $this->get('/cards')->assertDontSee(route('cards.show', 'zarub'))->assertDontSee(route('cards.show', 'pipl'));
        $plans = $this->get('/tools')->assertOk()->viewData('cardPlans');
        $this->assertSame(['altyn', 'kartli-basic', 'kartli-premium'], array_column($plans, 'id'));
    }

    public function test_catalog_shows_only_the_last_rate_and_does_not_treat_missing_issue_fees_as_free(): void
    {
        $this->withoutVite();
        $this->seed(CardSeeder::class);
        $basic = DB::table('card_plans')->where('slug', 'kartli-basic')->sole();
        $quote = (array) DB::table('exchange_rates')->where('card_plan_id', $basic->id)->sole();
        unset($quote['id'], $quote['plan_key']);
        foreach (['2026-12-19' => 936500, '2026-11-14' => 990000] as $day => $units) {
            DB::table('exchange_rates')->insert([
                'effective_at' => $day, 'rub_ten_thousandths' => $units,
            ] + $quote);
        }
        DB::table('card_fees')->where(['card_plan_id' => $basic->id, 'operation' => 'issue'])
            ->update(['closed_at' => DB::raw('observed_at')]);

        $this->get('/cards/kartli')->assertOk()->assertSeeText('93,65 ₽/$')->assertSeeText('Нет данных');
        $plans = collect($this->get('/find')->assertOk()->viewData('cardPlans'))->keyBy('id');
        $this->assertSame(93.65, $plans['kartli-basic']['rate']);
        $this->assertNull($plans['kartli-basic']['issueRub']);
        $this->assertNull($plans['kartli-basic']['issueUsd']);
        $this->assertTrue($plans['kartli-basic']['featured']);
        $this->assertFalse($plans['kartli-travel']['featured']);
        $this->assertFalse($plans['pipl']['compareSubscriptions']);
        DB::table('card_providers')->update(['is_published' => false]);
        $this->get('/cards')->assertOk()->assertSeeText('Пока нет опубликованных карт.');
        $this->get('/tools')->assertOk()->assertViewHas('cardPlans', []);
    }

    public function test_published_altyn_terms_survive_log_cleanup_and_use_the_current_fee(): void
    {
        $this->withoutVite();
        foreach ([AltynCardTerms::SOURCE, AltynCardTerms::SECONDARY_SOURCE] as $url) {
            Http::fakeSequence($url)->pushFile(__DIR__.'/../Fixtures/altyn-card.html');
        }
        foreach ([AltynCardTerms::REFERENCE, AltynCardTerms::SECONDARY_REFERENCE] as $url) {
            Http::fakeSequence($url)->pushFile(__DIR__.'/../Fixtures/altyn-faq.html');
        }
        Http::fakeSequence(AltynCardTerms::ARTICLE)->pushFile(__DIR__.'/../Fixtures/altyn-limits.html');
        $result = app(ParserRunner::class)->check(app(AltynCardTerms::class), 'schedule');
        $this->assertSame('baseline', $result['status']);
        DB::table('parser_runs')->delete();
        $id = DB::table('card_plans')->where('slug', 'altyn')->soleValue('id');
        DB::table('card_fees')->where(['card_plan_id' => $id, 'operation' => 'issue'])->update(['fixed_minor' => 307500]);

        $this->get('/cards/altyn')->assertOk()->assertSeeText('3 075 ₽')->assertSeeText('Лакоба, 35')
            ->assertSeeText('СБП · Банковские реквизиты · Стейблкоины');
        $this->assertSame(307500, $this->get('/find')->assertOk()->viewData('altynCard')['terms']['issue']['kopecks']);
        Http::assertSentCount(5);
    }
}
