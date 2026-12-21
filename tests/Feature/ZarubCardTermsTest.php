<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Cards\CardSynchronizer;
use App\Parsers\Cards\Zarub;
use App\Parsers\ParserRunner;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laratesto\Attribute\RefreshDatabase;
use MoonShine\Laravel\Models\MoonshineUser;
use Testo\Assert;
use Testo\Test;

#[RefreshDatabase]
class ZarubCardTermsTest extends ParserTestCase
{
    protected function setUpLaravel(): void
    {
        parent::setUpLaravel();
        $this->withoutVite();
        Carbon::setTestNow(Carbon::parse('2026-12-21 10:00:00', 'UTC'));
    }

    #[Test]
    public function test_only_a_complete_online_check_creates_the_first_plan_and_its_price_history(): void
    {
        $cards = app(CardSynchronizer::class);
        $cards->sync();
        $providerId = DB::table('card_providers')->where('slug', 'zarub')->soleValue('id');
        $this->assertDatabaseMissing('card_plans', ['provider_id' => $providerId]);
        $this->assertDatabaseMissing('sources', ['url' => Zarub::SOURCE]);
        Http::assertNothingSent();

        $html = $this->fixture('zarub-tariffs.html');
        $updated = str_replace(['19<!--', '0,35 $'], ['23<!--', '0,45 $'], $html);
        $virtual = $this->fixture('zarub-virtual.html');
        $loading = '<meta name="robots" content="noindex, noarchive"><body><div class="gorizontal-vertikal"><img></div></body>';
        Http::fakeSequence(Zarub::SOURCE)->push($loading)->push($html)->push($updated)->push($updated);
        Http::fakeSequence(Zarub::REFERENCE)->pushStatus(503)->push($virtual)->push($virtual);
        $runner = app(ParserRunner::class);
        $parser = app(Zarub::class);
        Assert::same($runner->check($parser, 'cli', $html, $virtual)['status'], 'baseline');
        $pending = $runner->check($parser, 'cli');
        Assert::same($pending['status'], 'failed');
        Assert::string($pending['error'])->contains('промежуточную страницу');
        Assert::same($runner->check($parser, 'cli')['status'], 'failed');
        $cards->sync();
        $this->assertDatabaseMissing('card_plans', ['provider_id' => $providerId]);
        Assert::false(collect($this->page('/find')->assertOk()->cardPlans())->contains('id', 'zarub'));

        Assert::same($runner->check($parser, 'cli')['status'], 'baseline');
        $planId = DB::table('card_plans')->where('provider_id', $providerId)->soleValue('id');
        Assert::same($runner->check($parser, 'cli')['status'], 'unchanged');
        $cards->sync();
        Assert::same(DB::table('card_plans')->where('provider_id', $providerId)->soleValue('id'), $planId);
        $fees = DB::table('card_fees')->where('card_plan_id', $planId);
        Assert::same((clone $fees)->where('operation', 'issue')->soleValue('fixed_minor'), 2300);
        Assert::same((clone $fees)->where('operation', 'purchase')->soleValue('fixed_minor'), 45);
        Assert::same(DB::table('exchange_rates')->where('card_plan_id', $planId)->soleValue('kind'), 'estimate');
        $this->page('/cards')->assertOk()->assertSee(route('cards.show', 'zarub'));
        $this->page('/cards/zarub')->assertOk()->assertSeeText('23 $')->assertSeeText('0,45 $');
    }

    #[Test]
    public function test_admin_check_downloads_virtual_visa_terms_and_publishes_separate_fees(): void
    {
        Http::fakeSequence(Zarub::SOURCE)->pushFile(__DIR__.'/../Fixtures/zarub-tariffs.html');
        Http::fakeSequence(Zarub::REFERENCE)->pushFile(__DIR__.'/../Fixtures/zarub-virtual.html');
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $history = self::PAGE.'?history=zarub.card-terms';
        $this->page($history)->assertOk()->assertSeeText('Тариф пока не опубликован')->assertDontSee(route('cards.show', 'zarub'));
        $this->post('/admin/parsers/zarub.card-terms/check')->assertRedirect($history);
        $this->page($history)->assertOk()->assertSeeText('Zarub · виртуальная Visa')->assertSee(route('cards.show', 'zarub'));
        Http::assertSentCount(2);
        $this->assertDatabaseHas('parser_runs', [
            'parser_key' => Zarub::KEY, 'status' => 'baseline', 'origin' => 'admin', 'reference_url' => Zarub::REFERENCE,
        ]);
        $this->page('/cards/zarub')->assertOk()->assertSeeText('Автопроверка · 21.12.2026')
            ->assertSeeText('отдельная карта')
            ->assertSeeText('19 $')->assertSeeText('Бесплатно')->assertSeeTextInOrder(['Минимальное пополнение карты', '10 $'])
            ->assertSeeText('7%, минимум 1 ₽')->assertSeeText('1,5%')->assertSeeText('0,35 $')
            ->assertSeeTextInOrder(['Регион для оценки налога', 'Сингапур'])
            ->assertSeeText('от 3%, минимум 1 $')->assertSeeText('Примерный курс')->assertSeeText('101,51 ₽/$')
            ->assertSeeTextInOrder(['Ограничения карты', 'Для оплаты в интернете', 'Оплата на кассе', 'Нет', 'Снятие наличных', 'Нет'])
            ->assertSeeText('Для виртуальной Visa эти списки не подтверждены')
            ->assertSeeTextInOrder(['Непал, Россия', 'Новая Зеландия, Бразилия', '4816', 'Информационные сервисы', '5816', 'Игры'])
            ->assertSee(Zarub::REFERENCE)->assertSee(Zarub::SOURCE.'#card-restrictions')
            ->assertDontSeeText('Автоматической проверки пока нет')->assertDontSeeText('149 $');
        $plan = collect($this->page('/find')->assertOk()->cardPlans())->sole('id', 'zarub');
        Assert::same($plan['rate'], 101.5092);
        Assert::true($plan['rateIsEstimated']);
        Assert::same($plan['topupPercent'], 7.0);
        Assert::same($plan['minBankFeeRub'], 1.0);
        Assert::same($plan['transferPercent'], 1.5);
        Assert::same($plan['purchaseFeeUsd'], 0.35);
        Assert::same($plan['issueUsd'], 19.0);
        Assert::same($plan['minTransferUsd'], 10.0);
        Assert::same($plan['minTransferBasis'], 'net');
        Assert::same($plan['estimatedTaxRegion'], 'SG');
        Assert::null($plan['country']);
        Assert::null($plan['billingCountry']);
        Assert::null($plan['minFundingRub']);
    }

    #[Test]
    public function test_restrictions_follow_the_linked_cards_and_reject_incomplete_updates(): void
    {
        $html = $this->fixture('zarub-tariffs.html');
        $linked = str_replace('<h3>Виртуальная</h3>', '<h3>Виртуальная</h3><a href="#card-restrictions">Подробнее</a>', $html);
        $virtual = $this->fixture('zarub-virtual.html');
        Http::fakeSequence(Zarub::SOURCE)->push($html)->push($linked)
            ->push(str_replace('5816', '4816', $html))->push($html);
        Http::fakeSequence(Zarub::REFERENCE)->push($virtual)->push($virtual)->push('<html></html>');
        $parser = app(Zarub::class);
        $runner = app(ParserRunner::class);
        $first = $runner->check($parser, 'cli');
        Assert::same($first['records']['restrictions']['cards'], ['apple-pay' => 'Apple Pay / G Pay', 'physical' => 'Физическая']);
        Assert::same($first['records']['virtual_rules'], ['cash_withdrawal' => false, 'in_store' => false]);
        Assert::same($runner->check($parser, 'cli')['status'], 'changed');
        Assert::same($runner->check($parser, 'cli')['status'], 'failed');
        Assert::same($runner->check($parser, 'cli')['status'], 'failed');
        app(CardSynchronizer::class)->sync();
        $this->page('/cards/zarub')->assertOk()->assertDontSeeText('Для виртуальной Visa эти списки не подтверждены')
            ->assertSeeText('5816')->assertSeeText('Непал, Россия');
    }

    #[Test]
    public function test_changed_fees_and_rate_are_synced_only_from_complete_online_responses(): void
    {
        $html = $this->fixture('zarub-tariffs.html');
        $virtual = $this->fixture('zarub-virtual.html');
        Http::fakeSequence(Zarub::REFERENCE)->push($virtual)->push($virtual)->push($virtual);
        $changed = str_replace(
            ['19<!--', '7<!--', '1,5%', '0,35 $', '101.50919999999999', '10<!--', '0&nbsp;$ в месяц', '3%'],
            ['23<!--', '8<!--', '2.25%', '0,45 $', '102.3', '15<!--', '2&nbsp;$ в месяц', '4%'],
            $html,
        );
        Http::fakeSequence(Zarub::SOURCE)->push($html)->push($changed)->push($changed)
            ->push(str_replace('data-product="virtual"', 'data-product="other"', $html))
            ->push(str_replace('1,5%', '100%', $html))
            ->push($html.'<script>{"usdRub":90}</script>')->pushStatus(503);
        $parser = app(Zarub::class);
        $runner = app(ParserRunner::class);
        Assert::same($runner->check($parser, 'cli')['status'], 'baseline');
        Assert::same($runner->check($parser, 'cli')['status'], 'changed');
        $id = DB::table('card_plans')->where('slug', 'zarub')->value('id');
        $fees = DB::table('card_fees')->where(['card_plan_id' => $id, 'operation' => 'purchase']);
        Assert::same($fees->count(), 2);
        Carbon::setTestNow(now()->addDay());
        Assert::same($runner->check($parser, 'cli')['status'], 'unchanged');
        Carbon::setTestNow(now()->addDay());
        foreach (range(1, 4) as $attempt) {
            Assert::same($runner->check($parser, 'cli')['status'], 'failed');
        }
        Assert::same($runner->check($parser, 'cli', $html, $virtual)['status'], 'baseline');
        app(CardSynchronizer::class)->sync();

        Assert::same($fees->count(), 2);
        Assert::same($fees->whereNull('closed_at')->value('fixed_minor'), 45);
        $this->page('/cards/zarub')->assertOk()->assertSeeText('Автопроверка · 22.12.2026')
            ->assertSeeText('23 $')->assertSeeText('2 $/мес.')->assertSeeTextInOrder(['Минимальное пополнение карты', '15 $'])
            ->assertSeeText('8%, минимум 1 ₽')->assertSeeText('2,25%')->assertSeeText('0,45 $')
            ->assertSeeText('от 4%, минимум 1 $')->assertSeeText('102,30 ₽/$');
        $plan = collect($this->page('/tools')->assertOk()->cardPlans())->sole('id', 'zarub');
        Assert::same($plan['rate'], 102.3);
        Assert::same($plan['topupPercent'], 8.0);
        Assert::same($plan['transferPercent'], 2.25);
        Assert::same($plan['purchaseFeeUsd'], 0.45);
        Assert::same($plan['minTransferUsd'], 15.0);
        Assert::same($plan['estimatedTaxRegion'], 'SG');
    }
}
