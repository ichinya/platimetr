<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Parsers\Cards\AltynCardTerms;
use App\Parsers\ParserRunner;
use App\Parsers\Rates\CbrUsdRate;
use Database\Seeders\CardSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Laratesto\Attribute\RefreshDatabase;
use Testo\Assert;
use Testo\Test;
use Tests\TestCase;

#[RefreshDatabase]
class CardPagesTest extends TestCase
{
    protected function setUpLaravel(): void
    {
        $this->seed(CardSeeder::class);
        $this->withoutVite();
        Carbon::setTestNow(Carbon::parse('2026-12-19 10:00:00', 'UTC'));
        Http::preventStrayRequests();
    }

    #[Test]
    public function test_card_directory_and_public_pages_are_accessible_without_javascript(): void
    {
        $this->page('/')->assertOk()->assertSee(route('cards.index'));
        $this->page('/find')->assertOk()->assertSee('data-cards-url="/cards"', false);
        $this->page('/tools')->assertOk()->assertSee('data-cards-url="/cards"', false);
        $response = $this->page('/cards')->assertOk()->assertViewIs('cards.index');
        foreach (['altyn', 'kartli', 'zarub', 'pipl'] as $slug) {
            $response->assertSee(route('cards.show', $slug));
        }
        $this->page('/cards/unknown')->assertNotFound();
        $this->page('/cards/kartli/unknown')->assertNotFound();
        $this->page('/cards/kartli')->assertOk()->assertSeeText('Сингапур')
            ->assertDontSeeText('Пэйджин')->assertDontSeeText('Госуслуги')
            ->assertSeeTextInOrder(['Для подписок', '990 ₽', 'Для путешествий', '2 990 ₽', 'Premium', '9 990 ₽'])
            ->assertSeeText('СБП от 1 500 ₽')->assertSeeText('Пример · октябрь 2026')
            ->assertSee('id="kartli-travel"', false)->assertSee('https://kartli.io/tarify/');
        $this->page('/cards/zarub')->assertOk()->assertSeeText('19 $')->assertSeeText('7%, минимум 1 ₽')
            ->assertSeeText('1,5%')->assertSeeText('0,35 $')->assertSeeText('отдельная карта');
        $this->page('/cards/pipl')->assertOk()->assertSeeText('Архивный пример')
            ->assertSeeText('от 0,25 $')->assertSeeText('Уточняется')->assertSeeText('97,60 ₽/$');
        Http::assertNothingSent();
    }

    #[Test]
    public function test_missing_or_offline_snapshots_do_not_publish_historical_terms_as_current(): void
    {
        $parser = app(AltynCardTerms::class);
        $runner = app(ParserRunner::class);
        $runner->check($parser, 'cli', file_get_contents(__DIR__.'/../Fixtures/altyn-card.html'), file_get_contents(__DIR__.'/../Fixtures/altyn-faq.html'));
        $this->page('/cards/altyn')->assertOk()->assertSeeText('Условия ещё не загружены')->assertSeeText('Курс ещё не загружен')
            ->assertDontSeeText('2 990 ₽')->assertDontSeeText('85,91')->assertDontSeeText('0%')->assertDontSeeText('Сухум');
        $this->page('/cards')->assertOk()->assertSeeText('Условия ещё не загружены');
        Http::assertNothingSent();
    }

    #[Test]
    public function test_online_results_update_both_pages_and_survive_failed_checks(): void
    {
        $card = file_get_contents(__DIR__.'/../Fixtures/altyn-card.html');
        $faq = file_get_contents(__DIR__.'/../Fixtures/altyn-faq.html');
        foreach ([AltynCardTerms::SOURCE, AltynCardTerms::SECONDARY_SOURCE] as $url) {
            Http::fakeSequence($url)->push($card)->push(str_replace('2990', '3200.50', $card))->pushStatus(503);
        }
        foreach ([AltynCardTerms::REFERENCE, AltynCardTerms::SECONDARY_REFERENCE] as $url) {
            Http::fakeSequence($url)->push($faq)
                ->push(str_replace(['2&nbsp;990', '2 990', 'кошелька</th><td>0%'], ['3 200,50', '3 200,50', 'кошелька</th><td>0,75%'], $faq));
        }
        Http::fakeSequence(AltynCardTerms::ARTICLE)->pushFile(__DIR__.'/../Fixtures/altyn-limits.html')->pushStatus(503);
        Http::fake([CbrUsdRate::SOURCE.'*' => Http::response(file_get_contents(__DIR__.'/../Fixtures/cbr-usd.xml'))]);

        $runner = app(ParserRunner::class);
        $parser = app(AltynCardTerms::class);
        $runner->check($parser, 'schedule');
        $runner->check(app(CbrUsdRate::class), 'schedule');
        $this->page('/cards/altyn')->assertOk()
            ->assertSeeText('2 990 ₽')->assertSeeText('Автопроверка · 19.12.2026')
            ->assertSeeText('СБП · Банковские реквизиты · Стейблкоины')->assertSeeText('только со своих счетов')
            ->assertSeeText('50 000 $ за операцию, 200 000 $ в сутки')->assertSeeText('16 000 $ на операцию')
            ->assertSeeText('Источники указывают разные лимиты')->assertSeeText('совпали на обоих доменах')
            ->assertSeeText('1,5% + комиссия сети')->assertSeeText('1–3%, в среднем 1–2%')
            ->assertSeeText('Банк кошелька')->assertSeeText('Черноморский банк развития')->assertSeeText('Лакоба, 35')
            ->assertSeeText('Госуслуги или фото паспорта и селфи')->assertSeeText('ООО Банк «Пэйджин»')
            ->assertSeeText('ООО РНКО «Платежный конструктор»')->assertSeeText('прежнее название банка')
            ->assertSeeTextInOrder(['Эмитент карты USD', 'в условиях не названы', 'Эмитент карты RUB', 'Банк Пэйджин', 'МИР'])
            ->assertSeeText('Сингапур')->assertSeeText('«Карта» → «Онлайн оплата»')->assertSeeText('Telegram')
            ->assertSeeText('Фактический курс оплаты смотрите в кошельке')->assertSeeText('≈ 86,37 ₽/$')
            ->assertSee(AltynCardTerms::SOURCE)->assertSee(AltynCardTerms::REFERENCE);

        $this->travel(1)->day();
        Assert::same($runner->check($parser, 'schedule')['status'], 'changed');
        $this->travel(1)->day();
        Assert::same($runner->check($parser, 'schedule')['status'], 'failed');
        foreach (['/cards', '/cards/altyn'] as $url) {
            $this->page($url)->assertOk()->assertSeeText('3 200,50 ₽')->assertSeeText('Автопроверка · 20.12.2026')
                ->assertSeeTextInOrder(['Примерный курс', '≈ 86,37 ₽/$', '19.12.2026'])
                ->assertDontSeeText('3,5%')->assertDontSeeText('83,4458 ₽/$');
        }
        $this->page('/cards/altyn')->assertSeeText('0,75%')->assertDontSeeText('2 990 ₽')
            ->assertDontSeeText('По статье Алтына о картах');
        Http::assertSentCount(12);
    }
}
