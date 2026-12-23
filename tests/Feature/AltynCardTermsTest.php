<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Cards\CardSynchronizer;
use App\Parsers\Cards\Altyn;
use App\Parsers\ParserRunner;
use App\Parsers\Support\ParserHistory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laratesto\Attribute\RefreshDatabase;
use MoonShine\Laravel\Models\MoonshineUser;
use Testo\Assert;
use Testo\Test;
use Tests\TestCase;

#[RefreshDatabase]
class AltynCardTermsTest extends TestCase
{
    private string $card;

    private string $faq;

    protected function setUpLaravel(): void
    {
        Http::preventStrayRequests();
        $this->withoutVite();
        $this->card = $this->fixture('altyn-card.html');
        $this->faq = $this->fixture('altyn-faq.html');
        Http::fakeSequence(Altyn::ARTICLE)->pushFile(__DIR__.'/../Fixtures/altyn-limits.html')->pushFile(__DIR__.'/../Fixtures/altyn-limits.html');
    }

    private function matchingMirror(): void
    {
        $card = str_replace('altyn.one', 'altyn.in', $this->card);
        Http::fakeSequence(Altyn::SECONDARY_SOURCE)->push($card)->push($card);
        Http::fakeSequence(Altyn::SECONDARY_REFERENCE)->push($this->faq)->push($this->faq);
    }

    #[Test]
    public function test_admin_checks_both_sources_and_only_card_calculators_receive_the_terms(): void
    {
        $this->matchingMirror();
        Http::fake([
            Altyn::SOURCE => Http::response($this->card),
            Altyn::REFERENCE => Http::response($this->faq),
        ]);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $history = '/admin/page/parsers?history=altyn.card-terms';
        $this->page('/find')->assertViewHas('altynCard', null);
        $this->post('/admin/parsers/altyn.card-terms/check')->assertRedirect($history);
        Http::assertSentCount(5);
        foreach ([Altyn::SOURCE, Altyn::REFERENCE, Altyn::SECONDARY_SOURCE, Altyn::SECONDARY_REFERENCE, Altyn::ARTICLE] as $source) {
            Http::assertSent(static fn (Request $request): bool => $request->url() === $source && $request->hasHeader('Accept', 'text/html'));
        }
        $this->page($history)->assertOk()->assertSeeText('Выпуск 2 990 ₽')->assertSeeText('50 000 USD')
            ->assertSeeText('1,50% + комиссия сети')->assertSeeText('Сингапур')->assertSee(Altyn::REFERENCE)
            ->assertSeeText('Расхождение лимитов')->assertSeeText('16 000 USD')->assertSee(Altyn::SECONDARY_REFERENCE)
            ->assertSeeText('Госуслуги')->assertSeeText('Эмитент карты RUB')->assertSeeText('Банк Пэйджин')
            ->assertDontSee('/admin/parsers/altyn.card-terms/sync');
        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('product_plans', 0);
        $this->assertDatabaseHas('parser_runs', ['parser_key' => 'altyn.card-terms', 'status' => 'baseline', 'catalog_sync' => null]);

        $snapshot = $this->page('/find')->assertOk()->altynCard();
        $this->page('/tools')->assertOk()->assertViewHas('altynCard', $snapshot);
        $terms = $snapshot['terms'];
        Assert::true($terms['comparison']['domains_agree']);
        Assert::same($terms['article_limits']['per_payment_usd'], 16_000);
        Assert::same($terms['issue']['kopecks'], 299_000);
        Assert::same($terms['purchase']['bps'], 0);
        Assert::same($terms['maintenance']['kopecks'], 0);
        Assert::same($terms['transfer']['bps'], 100);
        Assert::same($terms['stablecoin_withdrawal']['bps'], 150);
        Assert::same($terms['limits']['per_day_usd'], 200_000);
        Assert::same($terms['third_currency']['max_bps'], 300);
        Assert::same($terms['third_currency']['average_max_bps'], 200);
        Assert::same($terms['topup']['methods'], ['СБП', 'Банковские реквизиты', 'Стейблкоины']);
        Assert::true($terms['topup']['own_accounts_only']);
        Assert::same($terms['card']['billing_path'], '«Карта» → «Онлайн оплата»');
        Assert::same($terms['card']['confirmation'], 'Telegram');
        Assert::true($terms['verification']['required']);
        $this->assertDatabaseHas('card_plans', ['slug' => 'altyn', 'verification_required' => true]);
        Assert::same($terms['verification']['methods'], ['Госуслуги', 'фото паспорта и селфи']);
        Assert::same($terms['rub_card'], ['issuer' => 'Банк Пэйджин', 'network' => 'МИР']);
        Assert::array($terms['card'])->doesNotHaveKeys('issuer');
        Assert::true($terms['card']['nfc']);
        Assert::same($terms['wallet_bank']['name'], 'Черноморский банк развития');
        Assert::same($terms['wallet_bank']['license'], '011');
        Assert::array($terms)->doesNotHaveKeys('rate');
    }

    #[Test]
    public function test_unrecognised_faq_answers_do_not_confirm_services_or_discard_prices(): void
    {
        $parser = app(Altyn::class);
        $terms = $parser->applyReference($parser->parse($this->card), str_replace(
            ['Да, карту USD', 'q-top-up-answer', 'по карте USD приходят', 'Страну и адрес'],
            ['Нет, карту USD', 'q-other-answer', 'по карте RUB приходят', 'Обновление'],
            $this->faq,
        ))->records;
        Assert::array($terms['card'])->doesNotHaveKeys('nfc');
        Assert::array($terms['card'])->doesNotHaveKeys('billing_path');
        Assert::array($terms['card'])->doesNotHaveKeys('confirmation');
        Assert::same($terms['topup'], ['bps' => 0]);
        Assert::same($terms['issue']['kopecks'], 299_000);
    }

    #[Test]
    public function test_verification_and_issuer_are_read_only_from_their_own_sections(): void
    {
        $parser = app(Altyn::class);
        $faq = str_replace(
            ['q-verification-answer', 'q-rub-card-answer', 'Страна выпуска</th>'],
            ['q-previous-verification-answer', 'q-previous-card-answer', 'Банк-эмитент</th><td>Другой банк</td></tr><tr><th>Страна выпуска</th>'],
            $this->faq,
        );
        $terms = $parser->applyReference($parser->parse($this->card), $faq)->records;
        Assert::array($terms)->doesNotHaveKeys('verification');
        Assert::array($terms)->doesNotHaveKeys('rub_card');
        Assert::same($terms['card']['issuer'], 'Другой банк');
    }

    #[Test]
    public function test_incomplete_or_conflicting_conditions_keep_the_previous_online_snapshot(): void
    {
        $this->matchingMirror();
        Http::fakeSequence(Altyn::SOURCE)
            ->push($this->card)->push(str_replace('RUB', 'EUR', $this->card))
            ->push(str_replace('200 000', '15 000', $this->card))
            ->push($this->card)->push($this->card)->push($this->card)->push($this->card)->push($this->card);
        Http::fakeSequence(Altyn::REFERENCE)
            ->push($this->faq)->push(str_replace('2 990', '9 990', $this->faq))
            ->push(str_replace('0 %', '1 %', $this->faq))
            ->push(str_replace('Пополнение кошелька', 'Другой сбор', $this->faq))
            ->pushStatus(503)->push($this->faq);
        $parser = app(Altyn::class);
        $runner = app(ParserRunner::class);
        Assert::same($runner->check($parser, 'schedule')['status'], 'baseline');
        $previous = ParserHistory::latestSnapshot(app(Altyn::class)) ?? throw new \LogicException('Missing card snapshot');
        for ($i = 0; $i < 6; $i++) {
            Assert::same($runner->check($parser, 'schedule')['status'], 'failed');
            Assert::same(ParserHistory::latestSnapshot(app(Altyn::class)), $previous);
        }
        $this->travel(1)->day();
        Assert::same($runner->check($parser, 'schedule')['status'], 'unchanged');
        $current = ParserHistory::latestSnapshot(app(Altyn::class)) ?? throw new \LogicException('Missing card snapshot');
        Assert::notSame($current['checked_on'], $previous['checked_on']);
        Assert::same($current['terms'], $previous['terms']);
        Assert::same(DB::table('parser_runs')->whereNotNull('snapshot')->count(), 1);
    }

    #[Test]
    public function test_local_checks_do_not_publish_terms_or_hide_a_change_on_the_website(): void
    {
        $other = str_replace('2990', '3200.50', $this->card);
        $faq = str_replace(['2&nbsp;990', '2 990', 'кошелька</th><td>0%'], ['3 200,50', '3 200,50', 'кошелька</th><td>0,75%'], $this->faq);
        Http::fakeSequence(Altyn::SOURCE)->push($this->card)->push($other);
        Http::fakeSequence(Altyn::REFERENCE)->push($this->faq)->push($faq);
        Http::fakeSequence(Altyn::SECONDARY_SOURCE)->push($this->card)->push($other);
        Http::fakeSequence(Altyn::SECONDARY_REFERENCE)->push($this->faq)->push($faq);
        $parser = app(Altyn::class);
        $runner = app(ParserRunner::class);
        $runner->check($parser, 'schedule');
        Assert::null($runner->check($parser, 'cli', $other, $faq)['error']);
        Assert::same((ParserHistory::latestSnapshot(app(Altyn::class)) ?? throw new \LogicException('Missing card snapshot'))['terms']['issue']['kopecks'], 299_000);
        Assert::same($runner->check($parser, 'admin')['status'], 'changed');
        $terms = (ParserHistory::latestSnapshot(app(Altyn::class)) ?? throw new \LogicException('Missing card snapshot'))['terms'];
        Assert::same($terms['issue']['kopecks'], 320_050);
        Assert::same($terms['topup']['bps'], 75);
        Assert::same(json_decode((string) DB::table('parser_runs')->latest('id')->value('changed_keys'), true), ['issue', 'topup']);
    }

    #[Test]
    public function test_different_fees_and_missing_mirror_leave_confirmed_terms_in_place(): void
    {
        Http::fakeSequence(Altyn::SOURCE)->push($this->card)->push($this->card)->push($this->card);
        Http::fakeSequence(Altyn::REFERENCE)->push($this->faq)->push($this->faq)->push($this->faq);
        Http::fakeSequence(Altyn::SECONDARY_SOURCE)->push($this->card)->push($this->card)->pushStatus(503);
        Http::fakeSequence(Altyn::SECONDARY_REFERENCE)->push($this->faq)
            ->push(str_replace('кошелька</th><td>0%', 'кошелька</th><td>2%', $this->faq));
        $parser = app(Altyn::class);
        $runner = app(ParserRunner::class);
        Assert::same($runner->check($parser, 'schedule')['status'], 'baseline');
        $original = ParserHistory::latestSnapshot(app(Altyn::class));
        $this->travel(1)->day();
        Assert::same($runner->check($parser, 'schedule')['status'], 'failed');
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $this->page('/admin/page/parsers?history=altyn.card-terms')->assertOk()
            ->assertSeeText('Расхождение условий altyn.one / altyn.in')->assertSeeText('0,00% / 2,00%');
        Assert::string($runner->check($parser, 'schedule')['error'])->contains('altyn.in');
        Assert::same(ParserHistory::latestSnapshot(app(Altyn::class)), $original);
        Assert::same(DB::table('parser_runs')->whereNotNull('snapshot')->count(), 1);
    }

    #[Test]
    public function test_warning_disappears_when_both_sites_adopt_the_limits_in_the_article(): void
    {
        $revised = str_replace('До 50\u00a0000 $ на одну операцию и до 200 000 $ в сутки.', '16 000 $ на одну операцию, дневного и месячного лимита нет.', $this->card);
        foreach ([Altyn::SOURCE, Altyn::SECONDARY_SOURCE] as $url) {
            Http::fakeSequence($url)->push($this->card)->push($revised);
        }
        foreach ([Altyn::REFERENCE, Altyn::SECONDARY_REFERENCE] as $url) {
            Http::fakeSequence($url)->push($this->faq)->push($this->faq);
        }
        $runner = app(ParserRunner::class);
        $parser = app(Altyn::class);
        $runner->check($parser, 'schedule');
        $this->page('/cards/altyn')->assertSeeText('Источники указывают разные лимиты');
        $result = $runner->check($parser, 'schedule');
        Assert::same($result['status'], 'changed');
        Assert::true($result['records']['article_limits']['agree']);
        Assert::null($result['records']['limits']['per_day_usd']);
        $this->page('/cards/altyn')->assertOk()->assertSeeText('16 000 $ на операцию')
            ->assertDontSeeText('Источники указывают разные лимиты')->assertDontSeeText('50 000 $');
    }

    #[Test]
    public function test_card_and_faq_from_different_domains_cannot_replace_verified_terms(): void
    {
        $run = [
            'parser_key' => Altyn::KEY, 'product_slug' => 'altyn', 'origin' => 'admin', 'status' => 'changed',
            'source_url' => Altyn::SOURCE, 'checked_at' => now(),
        ];
        DB::table('parser_runs')->insert($run + [
            'reference_url' => Altyn::REFERENCE,
            'snapshot' => json_encode(['issue' => ['kopecks' => 299_000]], JSON_THROW_ON_ERROR),
        ]);
        DB::table('parser_runs')->insert($run + [
            'reference_url' => Altyn::SECONDARY_REFERENCE,
            'snapshot' => json_encode(['issue' => ['kopecks' => 999_000]], JSON_THROW_ON_ERROR),
        ]);

        Assert::same(ParserHistory::latestSnapshot(app(Altyn::class))['terms']['issue']['kopecks'] ?? null, 299_000);
    }

    #[Test]
    public function test_legacy_online_snapshot_is_still_available_before_first_dual_check(): void
    {
        $parser = app(Altyn::class);
        $terms = $parser->applyReference($parser->parse(str_replace('altyn.one', 'altyn.in', $this->card)), $this->faq)->records;
        DB::table('parser_runs')->insert([
            'parser_key' => $parser->key(), 'product_slug' => 'altyn', 'origin' => 'admin', 'status' => 'baseline',
            'source_url' => Altyn::SECONDARY_SOURCE, 'reference_url' => Altyn::SECONDARY_REFERENCE,
            'snapshot' => json_encode($terms, JSON_THROW_ON_ERROR), 'checked_at' => now(),
        ]);
        app(CardSynchronizer::class)->sync();
        Assert::same((ParserHistory::latestSnapshot(app(Altyn::class)) ?? throw new \LogicException('Missing card snapshot'))['terms'], $terms);
        $this->page('/cards/altyn')->assertOk()->assertSeeText('2 990 ₽')->assertDontSeeText('совпали на обоих доменах');
    }
}
