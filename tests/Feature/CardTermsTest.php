<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Cards\CardSynchronizer;
use App\Domains\Cards\CardWriter;
use App\Domains\Cards\Data\CardUpdateData;
use App\Domains\Cards\Providers\Kartli as KartliProvider;
use App\Parsers\Cards\Kartli;
use App\Parsers\Cards\Pipl;
use App\Parsers\ParserRunner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laratesto\Attribute\RefreshDatabase;
use MoonShine\Laravel\Models\MoonshineUser;
use Testo\Assert;
use Testo\Test;

#[RefreshDatabase]
class CardTermsTest extends ParserTestCase
{
    #[Test]
    public function test_kartli_can_apply_terms_without_a_parser_run_or_http_request(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        $writer = app(CardWriter::class);
        $service = $writer->register(KartliProvider::slug(), KartliProvider::service());
        $tariff = [
            'issue_kop' => 135_000, 'months' => 24, 'free_reissue' => false, 'wallets' => true,
            'monthly_limit_cents' => 750_000, 'maintenance_cents' => 0, 'after_year_cents' => null,
            'inactive_cents' => 0, 'purchase_cents' => 15, 'verification_cents' => 0,
            'decline_cents' => 10, 'conversion_cents' => 25, 'conversion_bps' => 90,
        ];
        $update = new CardUpdateData(tariffs: [
            'checked_on' => '20.12.2026', 'source_url' => $service['url'], 'reference_url' => null,
            'terms' => [
                'kartli-basic' => $tariff, 'kartli-travel' => $tariff, 'kartli-premium' => $tariff,
                'funding' => [
                    'minimum_kop' => 100_000, 'day_kop' => 900_000, 'verified_day_kop' => 9_000_000,
                    'month_kop' => 50_000_000, 'fee_bps' => 0, 'refund_bps' => 500, 'refund_min_cents' => 200,
                ],
            ],
        ]);

        KartliProvider::sync($writer, $service, $update);
        $this->assertDatabaseCount('parser_runs', 0);
        $this->assertDatabaseCount('card_plans', 3);
        $this->page('/cards/kartli')->assertOk()->assertSeeText('1 350 ₽')->assertSeeText('24 месяцев');
    }

    #[Test]
    public function test_kartli_maps_columns_by_name_and_publishes_changes_without_overwriting_manual_rates(): void
    {
        $this->withoutVite();
        app(CardSynchronizer::class)->sync();
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $id = DB::table('card_plans')->where('slug', 'kartli-basic')->soleValue('id');
        $this->post(route('card-plans.update', $id), ['name' => 'Базовая', 'is_published' => 1, 'rate' => '91.23'])->assertRedirect();
        $html = $this->fixture('kartli-tariffs.html');
        $updated = str_replace('<td>990 руб', '<td>1 280 руб', $html);
        Http::fakeSequence(Kartli::SOURCE)->push($html)->push($updated)->push($updated)
            ->push(str_replace('Premium', 'Новый тариф', $html))->push('Ошибка', 503);
        $runner = app(ParserRunner::class);
        $parser = app(Kartli::class);
        Assert::same($runner->check($parser, 'schedule')['status'], 'baseline');
        $plans = collect($this->page('/find')->assertOk()->cardPlans())->keyBy('id');
        Assert::same($plans['kartli-basic']['walletSupport'], false);
        Assert::same($plans['kartli-basic']['fundingWarningRub'], 9000);
        Assert::same($plans['kartli-basic']['dailyFundingRub'], 110_000);
        Assert::same($plans['kartli-basic']['monthlyFundingRub'], 620_000);
        Assert::same($plans['kartli-travel']['purchaseFeeUsd'], 0.2);
        Assert::same($plans['kartli-travel']['conversionBps'], 120);
        Assert::same($plans['kartli-premium']['monthlyLimitUsd'], 200_000.0);
        Assert::same($plans['kartli-basic']['rate'], 91.23);
        Assert::same($runner->check($parser, 'cli')['status'], 'changed');
        $this->post(route('card-plans.update', $id), [
            'name' => 'Базовая', 'is_published' => 1, 'issueRub' => '999', 'rate' => '93.14',
        ])->assertRedirect();
        $this->page('/cards/kartli')->assertOk()->assertSeeText('1 280 ₽')->assertSeeText('93,14 ₽/$')->assertDontSeeText('Архивный курс');
        $feeCount = DB::table('card_fees')->where('card_plan_id', $id)->count();
        Assert::same($runner->check($parser, 'admin')['status'], 'unchanged');
        Assert::same($runner->check($parser, 'schedule')['status'], 'failed');
        Assert::same($runner->check($parser, 'schedule')['status'], 'failed');
        Assert::same($runner->check($parser, 'cli', $html)['status'], 'baseline');
        app(CardSynchronizer::class)->sync();
        Assert::same(DB::table('card_fees')->where('card_plan_id', $id)->count(), $feeCount);
        $this->assertDatabaseHas('card_fees', ['card_plan_id' => $id, 'operation' => 'issue', 'fixed_minor' => 128_000, 'closed_at' => null]);
        $this->page('/cards/kartli')->assertOk()->assertSeeText('Автопроверка')->assertSeeText('Базовая')
            ->assertSeeText('1 280 ₽')->assertSeeText('93,14 ₽/$')->assertSeeText('110 000 ₽')
            ->assertSeeText('8%, минимум 4 $')->assertSeeText('Бесплатный перевыпуск')->assertDontSeeText('Автоматической проверки пока нет');
    }

    #[Test]
    public function test_kartli_verification_is_read_per_tariff_and_not_from_the_card_authorization_fee(): void
    {
        $this->withoutVite();
        $html = $this->fixture('kartli-tariffs.html');
        $row = '<tr><th>Верификация личности</th><td>Обязательна</td><td>Не требуется</td><td>Уточняется</td></tr>';
        Http::fakeSequence(Kartli::SOURCE)->push(str_replace('<tbody>', '<tbody>'.$row, $html))->push($html);
        $parser = app(Kartli::class);
        $runner = app(ParserRunner::class);
        $result = $runner->check($parser, 'schedule');
        Assert::true($result['records']['kartli-premium']['verification_required']);
        Assert::false($result['records']['kartli-basic']['verification_required']);
        Assert::array($result['records']['kartli-travel'])->doesNotHaveKeys('verification_required');
        $runner->check($parser, 'schedule');
        $this->assertDatabaseHas('card_plans', ['slug' => 'kartli-premium', 'verification_required' => true]);
        $this->assertDatabaseHas('card_plans', ['slug' => 'kartli-basic', 'verification_required' => false]);
        $this->assertDatabaseHas('card_plans', ['slug' => 'kartli-travel', 'verification_required' => null]);
        $this->page('/cards/kartli?verification=without')->assertOk()
            ->assertSeeText('При регистрации не нужна · вход через Telegram')
            ->assertSeeText('эмитент может запросить дополнительные данные')
            ->assertSee('id="kartli-basic"', false)->assertDontSee('id="kartli-travel"', false)->assertDontSee('id="kartli-premium"', false);
        $this->page('/cards/kartli?verification=with')->assertOk()
            ->assertSee('id="kartli-premium"', false)->assertDontSee('id="kartli-travel"', false)->assertDontSee('id="kartli-basic"', false);
    }

    #[Test]
    public function test_pipl_distinguishes_the_order_form_from_the_lower_minimum_in_the_new_help_page(): void
    {
        $this->withoutVite();
        Http::fake([
            Pipl::SOURCE => Http::response($this->fixture('pipl-cards.html')),
            Pipl::REFERENCE => Http::response('<div class="mw640"><div class="h2">SG | USD</div>
                <p>Поддерживаемые кошельки 🍎 Apple Pay. 🤖 Google Pay. 💬 WeChat Pay.</p>
                <p>При выпуске и последующих пополнениях минимальная сумма — 10 $.</p>
                <p>Где действуют ограничения на оплату Куба, Иран и Южный Судан.</p></div>'),
        ]);
        $result = app(ParserRunner::class)->check(app(Pipl::class), 'schedule');
        Assert::same($result['status'], 'baseline');
        $this->page('/cards/pipl')->assertOk()->assertSeeText('Куба, Иран, Южный Судан')
            ->assertSeeText('В справке указано 10 $, в форме выпуска — 25 $');
        $plan = collect($this->page('/tools')->cardPlans())->sole('id', 'pipl');
        Assert::same($plan['firstDepositUsd'], 25);
        Assert::same($plan['minTransferUsd'], 10.0);
        Assert::true($plan['availableForCalculator']);
    }

    #[Test]
    public function test_incomplete_pipl_terms_hide_unknown_limits_and_prevent_unreliable_calculations(): void
    {
        $this->withoutVite();
        Http::fake([
            Pipl::SOURCE => Http::response($this->fixture('pipl-cards.html')),
            Pipl::REFERENCE => Http::response($this->fixture('pipl-visa.html')),
        ]);
        app(ParserRunner::class)->check(app(Pipl::class), 'schedule');
        $id = DB::table('card_plans')->where('slug', 'pipl')->soleValue('id');
        DB::table('card_plans')->where('id', $id)->update(['details' => '{}', 'rules' => '{}']);
        DB::table('card_fees')->where(['card_plan_id' => $id, 'condition_code' => 'published_minimum'])->delete();
        DB::table('card_limits')->where(['card_plan_id' => $id, 'operation' => 'topup_usdt'])->delete();

        $this->page('/cards/pipl')->assertOk()->assertSeeText('от 25 $')
            ->assertDontSeeText('За весь срок действия')->assertDontSeeText('Страны с ограничениями')
            ->assertDontSeeText('Повторное пополнение через USDT');
        $plan = collect($this->page('/tools')->assertOk()->cardPlans())->sole('id', 'pipl');
        Assert::false($plan['availableForCalculator']);
        Assert::same($plan['firstDepositUsd'], 25);
        Assert::array($plan)->doesNotHaveKeys('topupFromPercent');
    }

    #[Test]
    public function test_pipl_uses_the_selected_virtual_card_and_requires_matching_rules_before_publishing(): void
    {
        $this->withoutVite();
        $html = $this->fixture('pipl-cards.html');
        $rules = $this->fixture('pipl-visa.html');
        Http::fakeSequence(Pipl::SOURCE)->push($html)->push($html)->push(str_replace('1&nbsp;012', '800', $html))
            ->push(str_replace('Универсальные карты', 'Другая карта', $html))
            ->push(str_replace('id=120', 'id=999', $html));
        Http::fakeSequence(Pipl::REFERENCE)->push($rules)->push($rules)->push(str_replace('SG | USD', 'HK | USD', $rules));
        $runner = app(ParserRunner::class);
        $parser = app(Pipl::class);
        Assert::true($parser->parse($html)->records['issue']['verification_required']);
        Assert::false($parser->parse(str_replace('Да, KYC необходимо проходить', 'Нет, KYC не требуется', $html))->records['issue']['verification_required']);
        Assert::same($runner->check($parser, 'cli', $html, $rules)['status'], 'baseline');
        $this->assertDatabaseCount('card_plans', 0);
        app(CardSynchronizer::class)->sync();
        $this->assertDatabaseHas('sources', ['url' => 'https://pipl.io/']);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $this->post('/admin/parsers/pipl.card-terms/check')->assertRedirect();
        $this->assertDatabaseHas('sources', ['url' => Pipl::SOURCE]);
        $this->page(self::PAGE)->assertOk()->assertSee('/cards/pipl')->assertSee('kartli.card-terms');
        Assert::same($runner->check($parser, 'schedule')['status'], 'unchanged');
        Assert::same($runner->check($parser, 'schedule')['status'], 'failed');
        Assert::same($runner->check($parser, 'schedule')['status'], 'failed');
        Assert::same($runner->check($parser, 'schedule')['status'], 'failed');
        $this->page('/cards/pipl')->assertOk()->assertSeeText('1 012 ₽')->assertSeeText('от 0,30 $')
            ->assertSeeText('Обязательна · через «Нейровижн»')->assertSee('href="https://kyc.neuro-vision.ru/"', false)
            ->assertSeeText('Архивный курс')->assertSeeText('2 440 ₽ за 25 $')->assertSeeText('от 3,5%')->assertSeeText('от 25 $')->assertSeeText('от 10 $')->assertSeeText('Куба, Иран')
            ->assertDontSeeText('Автоматической проверки пока нет');
        $plan = collect($this->page('/tools')->assertOk()->cardPlans())->sole('id', 'pipl');
        Assert::same($plan['issueRub'], 1012.0);
        Assert::same($plan['topupPercent'], 0.0);
        Assert::same($plan['topupFromPercent'], 3.5);
        Assert::same($plan['firstDepositUsd'], 25);
        Assert::same($plan['lifeMonths'], 24);
        Assert::null($plan['minTransferUsd']);
        Assert::same($plan['paymentLimitUsd'], 50_000.0);
        Assert::same($plan['dailyLimitUsd'], 200_000.0);
        Assert::true($plan['walletSupport']);
    }
}
