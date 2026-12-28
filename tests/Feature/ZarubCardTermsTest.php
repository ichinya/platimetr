<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Cards\CardSynchronizer;
use App\Parsers\Cards\Zarub;
use App\Parsers\ParserRunner;
use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laratesto\Attribute\RefreshDatabase;
use MoonShine\Laravel\Models\MoonshineUser;
use Testo\Assert;
use Testo\Expect;
use Testo\Test;
use UnexpectedValueException;

#[RefreshDatabase]
class ZarubCardTermsTest extends ParserTestCase
{
    private ResponseSequence $physicalPage;

    protected function setUpLaravel(): void
    {
        parent::setUpLaravel();
        $this->withoutVite();
        $this->physicalPage = Http::fakeSequence(Zarub::PHYSICAL)
            ->whenEmpty(fn () => Http::response($this->fixture('zarub-physical.html')));
        Carbon::setTestNow(Carbon::parse('2026-12-21 10:00:00', 'UTC'));
    }

    #[Test]
    public function test_only_a_complete_online_check_creates_the_three_plans_and_their_price_history(): void
    {
        $cards = app(CardSynchronizer::class);
        $cards->sync();
        $providerId = DB::table('card_providers')->where('slug', 'zarub')->soleValue('id');
        $this->assertDatabaseMissing('card_plans', ['provider_id' => $providerId]);
        $this->assertDatabaseMissing('sources', ['url' => Zarub::SOURCE]);
        Http::assertNothingSent();

        $html = $this->fixture('zarub-tariffs.html');
        $updated = str_replace(['19<!--', '"price":19', '0,35 $'], ['23<!--', '"price":23', '0,45 $'], $html);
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
        $planId = DB::table('card_plans')->where('slug', 'zarub')->soleValue('id');
        $stale = ['card_plan_id' => $planId, 'operation' => 'topup', 'period' => 'operation', 'currency' => 'RUB', 'method' => '*'];
        DB::table('card_limits')->insert($stale + [
            'minimum_minor' => 10_000, 'checked_at' => '2026-11-25',
            'source_id' => DB::table('card_plans')->where('id', $planId)->value('source_id'),
        ]);
        Assert::same($runner->check($parser, 'cli')['status'], 'unchanged');
        $this->assertDatabaseMissing('card_limits', $stale);
        $cards->sync();
        Assert::same(DB::table('card_plans')->where('slug', 'zarub')->soleValue('id'), $planId);
        Assert::same(DB::table('card_plans')->where('provider_id', $providerId)->count(), 3);
        $fees = DB::table('card_fees')->where('card_plan_id', $planId);
        Assert::same((clone $fees)->where('operation', 'issue')->soleValue('fixed_minor'), 2300);
        Assert::same((clone $fees)->where('operation', 'purchase')->soleValue('fixed_minor'), 45);
        Assert::same(DB::table('exchange_rates')->where('card_plan_id', $planId)->soleValue('kind'), 'estimate');
        $this->page('/cards')->assertOk()->assertSee(route('cards.show', 'zarub'));
        $this->page('/cards/zarub')->assertOk()->assertSeeText('23 $')->assertSeeText('0,45 $');
    }

    #[Test]
    public function test_admin_check_publishes_three_distinct_cards_and_separate_fees(): void
    {
        $html = strtr($this->fixture('zarub-tariffs.html'), [
            '<h3>Apple Pay / G Pay</h3>' => '<h3>Apple Pay / G Pay</h3><ul class="offer-checks"><li>Без верификации</li></ul>',
            '<ul class="offer-checks">' => '<ul class="offer-checks"><li>Верификация не требуется</li>',
        ]);
        Http::fakeSequence(Zarub::SOURCE)->push($html);
        Http::fakeSequence(Zarub::REFERENCE)->pushFile(__DIR__.'/../Fixtures/zarub-virtual.html');
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $history = self::PAGE.'?history=zarub.card-terms';
        $this->page($history)->assertOk()->assertSeeText('Тариф пока не опубликован')->assertDontSee(route('cards.show', 'zarub'));
        $this->post('/admin/parsers/zarub.card-terms/check')->assertRedirect($history);
        $this->page($history)->assertOk()->assertSeeText('Zarub · тарифы карт')->assertSee(route('cards.show', 'zarub'));
        Http::assertSentCount(3);
        $this->assertDatabaseHas('parser_runs', [
            'parser_key' => Zarub::KEY, 'status' => 'baseline', 'origin' => 'admin', 'reference_url' => Zarub::REFERENCE,
        ]);
        $this->page('/cards/zarub')->assertOk()->assertSeeText('Автопроверка · 21.12.2026')
            ->assertSeeText('Нужна для физической карты · вход через Telegram')
            ->assertSee('https://zarub.io/fizicheskaya-karta/')
            ->assertSee('href="https://zarub.io/?ref=fvm6U5"', false)
            ->assertSee('href="https://t.me/zarub_robot?start=ref_fvm6U5"', false)
            ->assertSee('href="https://max.ru/id2540296846_bot?start=ref_fvm6U5"', false)
            ->assertSeeText('отдельная карта')
            ->assertSeeText('19 $')->assertSeeText('Бесплатно')->assertSeeTextInOrder(['Минимальное пополнение карты', '10 $'])
            ->assertSeeText('7%, минимум 1 ₽')->assertSeeText('1,5%')->assertSeeText('0,35 $')
            ->assertSeeTextInOrder(['Регион для оценки налога', 'Сингапур'])
            ->assertSeeText('от 3%, минимум 1 $')->assertSeeText('Примерный курс')->assertSeeText('101,51 ₽/$')
            ->assertSeeTextInOrder(['Ограничения карты', 'Для оплаты в интернете', 'Оплата на кассе', 'Нет', 'Снятие наличных', 'Нет'])
            ->assertSeeText('Для виртуальной Visa эти списки не подтверждены')
            ->assertSeeTextInOrder(['Непал, Россия', 'Новая Зеландия, Бразилия', '4816', 'Информационные сервисы', '5816', 'Игры'])
            ->assertSee(Zarub::REFERENCE)->assertSee(Zarub::SOURCE.'#card-restrictions')
            ->assertDontSeeText('Автоматической проверки пока нет')->assertSeeText('30 $')->assertSeeText('149 $');
        $this->assertCalculatorCards();
        $this->assertDatabaseHas('card_plans', ['slug' => 'zarub-physical', 'verification_required' => true]);
        $this->assertDatabaseHas('card_plans', ['slug' => 'zarub-apple-pay', 'verification_required' => false]);
        $this->page('/cards?verification=without')->assertOk()
            ->assertSee(route('cards.show', ['service' => 'zarub', 'verification' => 'without']))
            ->assertSeeText('Виртуальная Visa')->assertSeeText('Apple Pay / G Pay')
            ->assertDontSeeText('Физическая')->assertDontSeeText('Нужна для физической карты');
        $this->page('/cards/zarub?verification=without')->assertOk()
            ->assertSeeText('19 $')->assertSeeText('30 $')->assertDontSeeText('149 $');
        $this->page('/cards/zarub?verification=with')->assertOk()
            ->assertSeeText('149 $')->assertSeeText('Нужен паспорт')
            ->assertDontSeeText('19 $')->assertDontSeeText('30 $')->assertDontSeeText('Для виртуальных карт документы');
        DB::table('card_plans')->where('slug', 'zarub')->update(['is_published' => false]);
        $this->page('/cards/zarub')->assertOk()->assertDontSeeText('Сингапур')
            ->assertDontSeeText('Снятие наличных')->assertSeeText('149 $');
    }

    #[Test]
    public function test_new_zarub_offer_notes_match_the_previous_terms_and_must_agree_with_the_calculator(): void
    {
        $html = $this->fixture('zarub-tariffs.html');
        $current = str_replace([
            '<dl class="offer-rows"><dt>Валюта карты</dt><dd>USD</dd></dl>',
            '<li>Минимальное пополнение — <!-- -->10<!-- -->&nbsp;$</li>',
            '<li>Обслуживание — 0&nbsp;$ в месяц</li>',
        ], [
            '<p class="offer-note">Покупки · USD</p><p class="offer-topup">Первое пополнение от 10&nbsp;$</p>',
            '',
            '<li>Обслуживание 0&nbsp;$/мес.</li>',
        ], $html);
        $parser = app(Zarub::class);
        Assert::same($parser->parse($current)->toRecords(), $parser->parse($html)->toRecords());

        Expect::exception(UnexpectedValueException::class);
        $parser->parse(str_replace('Первое пополнение от 10', 'Первое пополнение от 15', $current));
    }

    #[Test]
    public function test_card_verification_uses_the_stored_value_until_the_source_reports_a_change(): void
    {
        $html = $this->fixture('zarub-tariffs.html');
        $updated = str_replace('<h3>Apple Pay / G Pay</h3>', '<h3>Apple Pay / G Pay</h3><ul class="offer-checks"><li>Верификация обязательна</li></ul>', $html);
        Http::fakeSequence(Zarub::SOURCE)->push($html)->push($updated)->push($html);
        $this->physicalPage->push($this->fixture('zarub-physical.html'))->pushStatus(503);
        Http::fake([Zarub::REFERENCE => fn () => Http::response($this->fixture('zarub-virtual.html'))]);
        $parser = app(Zarub::class);
        $runner = app(ParserRunner::class);
        Assert::same($runner->check($parser, 'schedule')['status'], 'baseline');
        $this->assertDatabaseHas('card_plans', ['slug' => 'zarub-physical', 'verification_required' => true]);
        $this->assertDatabaseHas('card_plans', ['slug' => 'zarub', 'verification_required' => null]);
        $this->assertDatabaseHas('card_plans', ['slug' => 'zarub-apple-pay', 'verification_required' => null]);
        $this->page('/cards?verification=without')->assertOk()->assertDontSeeText('Zarub');
        $this->page('/cards/zarub?verification=without')->assertOk()->assertSeeText('Нет карт с выбранным условием.')
            ->assertDontSeeText('19 $')->assertDontSeeText('30 $')->assertDontSeeText('149 $');
        $this->page('/cards/zarub')->assertOk()->assertSeeText('Уточняется')->assertSeeText('С верификацией');
        $this->page('/cards/zarub?verification=with')->assertOk()->assertSeeText('149 $')->assertDontSeeText('30 $')->assertDontSeeText('19 $');
        Assert::same($runner->check($parser, 'schedule')['status'], 'changed');
        $this->page('/cards/zarub?verification=with')->assertOk()->assertSeeText('30 $')->assertSeeText('149 $')->assertDontSeeText('19 $');
        Assert::same($runner->check($parser, 'schedule')['status'], 'changed');
        $cards = collect($this->page('/find')->assertOk()->cardPlans())->keyBy('id');
        Assert::true($cards['zarub-apple-pay']['verificationRequired']);
        Assert::null($cards['zarub']['verificationRequired']);
        Assert::null($cards['zarub']['verificationLabel']);
    }

    private function assertCalculatorCards(): void
    {
        $plans = collect($this->page('/find')->assertOk()->cardPlans())->where('service', 'zarub')->keyBy('id');
        Assert::same($plans->count(), 3);
        $phone = $plans['zarub-apple-pay'];
        $physical = $plans['zarub-physical'];
        Assert::false($plans['zarub']['verificationRequired']);
        Assert::false($phone['verificationRequired']);
        Assert::true($physical['verificationRequired']);
        Assert::same($plans['zarub']['verificationLabel'], 'При выпуске обычно не нужна · вход через Telegram');
        Assert::same($phone['verificationLabel'], $plans['zarub']['verificationLabel']);
        Assert::same($physical['verificationLabel'], 'Нужен паспорт или удостоверение личности · вход через Telegram');
        Assert::same($phone['issueUsd'], 30.0);
        Assert::true($phone['walletSupport']);
        Assert::null($phone['monthlyUsd']);
        Assert::same($physical['issueUsd'], 149.0);
        Assert::same($physical['monthlyUsd'], 0.0);
        foreach ([$phone, $physical] as $variant) {
            Assert::same($variant['minTransferUsd'], 10.0);
            Assert::same($variant['rate'], 101.5092);
        }
        foreach ($plans as $variant) {
            Assert::same($variant['estimatedTaxRegion'], 'SG');
            Assert::null($variant['country']);
            Assert::null($variant['billingCountry']);
        }
        $plan = $plans['zarub'];
        Assert::same($plan['rate'], 101.5092);
        Assert::true($plan['rateIsEstimated']);
        Assert::same($plan['topupPercent'], 7.0);
        Assert::same($plan['minBankFeeRub'], 1.0);
        Assert::same($plan['transferPercent'], 1.5);
        Assert::same($plan['purchaseFeeUsd'], 0.35);
        Assert::same($plan['issueUsd'], 19.0);
        Assert::same($plan['minTransferUsd'], 10.0);
        Assert::same($plan['minTransferBasis'], 'net');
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
        $changed = $this->changedTariffs($html);
        Http::fakeSequence(Zarub::SOURCE)->push($html)->push($changed)->push($changed)
            ->push(str_replace('data-product="virtual"', 'data-product="other"', $html))
            ->push(str_replace('1,5%', '100%', $html))
            ->push($html.'<script>{"usdRub":90}</script>')
            ->push(str_replace('data-product="physical"', 'data-product="other"', $html))
            ->push(str_replace('"price":30', '"price":38', $html))
            ->push(str_replace('"minTopUp":10', '"minTopUp":18', $html))->pushStatus(503);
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
        foreach (range(1, 7) as $attempt) {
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
        $plans = collect($this->page('/tools')->assertOk()->cardPlans())->keyBy('id');
        Assert::same($plans['zarub-apple-pay']['minTransferUsd'], 20.0);
        Assert::same($plans['zarub-physical']['minTransferUsd'], 15.0);
        $plan = $plans['zarub'];
        Assert::same($plan['rate'], 102.3);
        Assert::same($plan['topupPercent'], 8.0);
        Assert::same($plan['transferPercent'], 2.25);
        Assert::same($plan['purchaseFeeUsd'], 0.45);
        Assert::same($plan['minTransferUsd'], 15.0);
        Assert::same($plan['estimatedTaxRegion'], 'SG');
    }

    private function changedTariffs(string $html): string
    {
        return str_replace(
            ['19<!--', '7<!--', '1,5%', '0,35 $', '101.50919999999999', '10<!--', '"price":19', '"price":30,"minTopUp":10', '"minTopUp":10', '0&nbsp;$', '3%'],
            ['23<!--', '8<!--', '2.25%', '0,45 $', '102.3', '15<!--', '"price":23', '"price":30,"minTopUp":20', '"minTopUp":15', '2&nbsp;$', '4%'],
            $html,
        );
    }
}
