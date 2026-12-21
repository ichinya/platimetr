<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Cards\CardSynchronizer;
use App\Parsers\Cards\AltynCardSnapshot;
use App\Parsers\Cards\AltynCardTerms;
use App\Parsers\ParserRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use MoonShine\Laravel\Models\MoonshineUser;
use Tests\TestCase;

class AltynCardTermsTest extends TestCase
{
    use RefreshDatabase;

    private string $card;

    private string $faq;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->withoutVite();
        $this->card = file_get_contents(__DIR__.'/../Fixtures/altyn-card.html');
        $this->faq = file_get_contents(__DIR__.'/../Fixtures/altyn-faq.html');
        Http::fakeSequence(AltynCardTerms::ARTICLE)->pushFile(__DIR__.'/../Fixtures/altyn-limits.html')->pushFile(__DIR__.'/../Fixtures/altyn-limits.html');
    }

    private function matchingMirror(): void
    {
        $card = str_replace('altyn.one', 'altyn.in', $this->card);
        Http::fakeSequence(AltynCardTerms::SECONDARY_SOURCE)->push($card)->push($card);
        Http::fakeSequence(AltynCardTerms::SECONDARY_REFERENCE)->push($this->faq)->push($this->faq);
    }

    public function test_admin_checks_both_sources_and_only_card_calculators_receive_the_terms(): void
    {
        $this->matchingMirror();
        Http::fake([
            AltynCardTerms::SOURCE => Http::response($this->card),
            AltynCardTerms::REFERENCE => Http::response($this->faq),
        ]);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $history = '/admin/page/parsers?history=altyn.card-terms';
        $this->get('/find')->assertViewHas('altynCard', null);
        $this->post('/admin/parsers/altyn.card-terms/check')->assertRedirect($history);
        Http::assertSentCount(5);
        foreach ([AltynCardTerms::SOURCE, AltynCardTerms::REFERENCE, AltynCardTerms::SECONDARY_SOURCE, AltynCardTerms::SECONDARY_REFERENCE, AltynCardTerms::ARTICLE] as $source) {
            Http::assertSent(fn (Request $request): bool => $request->url() === $source && $request->hasHeader('Accept', 'text/html'));
        }
        $this->get($history)->assertOk()->assertSeeText('Выпуск 2 990 ₽')->assertSeeText('50 000 USD')
            ->assertSeeText('1,50% + комиссия сети')->assertSeeText('Сингапур')->assertSee(AltynCardTerms::REFERENCE)
            ->assertSeeText('Расхождение лимитов')->assertSeeText('16 000 USD')->assertSee(AltynCardTerms::SECONDARY_REFERENCE)
            ->assertSeeText('Госуслуги')->assertSeeText('Эмитент карты RUB')->assertSeeText('Банк Пэйджин')
            ->assertDontSee('/admin/parsers/altyn.card-terms/sync');
        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('product_plans', 0);
        $this->assertDatabaseHas('parser_runs', ['parser_key' => 'altyn.card-terms', 'status' => 'baseline', 'catalog_sync' => null]);

        $snapshot = $this->get('/find')->assertOk()->viewData('altynCard');
        $this->get('/tools')->assertOk()->assertViewHas('altynCard', $snapshot);
        $terms = $snapshot['terms'];
        $this->assertTrue($terms['comparison']['domains_agree']);
        $this->assertSame(16000, $terms['article_limits']['per_payment_usd']);
        $this->assertSame(299000, $terms['issue']['kopecks']);
        $this->assertSame(0, $terms['purchase']['bps']);
        $this->assertSame(0, $terms['maintenance']['kopecks']);
        $this->assertSame(100, $terms['transfer']['bps']);
        $this->assertSame(150, $terms['stablecoin_withdrawal']['bps']);
        $this->assertSame(200000, $terms['limits']['per_day_usd']);
        $this->assertSame(300, $terms['third_currency']['max_bps']);
        $this->assertSame(200, $terms['third_currency']['average_max_bps']);
        $this->assertSame(['СБП', 'Банковские реквизиты', 'Стейблкоины'], $terms['topup']['methods']);
        $this->assertTrue($terms['topup']['own_accounts_only']);
        $this->assertSame('«Карта» → «Онлайн оплата»', $terms['card']['billing_path']);
        $this->assertSame('Telegram', $terms['card']['confirmation']);
        $this->assertTrue($terms['verification']['required']);
        $this->assertSame(['Госуслуги', 'фото паспорта и селфи'], $terms['verification']['methods']);
        $this->assertSame(['issuer' => 'Банк Пэйджин', 'network' => 'МИР'], $terms['rub_card']);
        $this->assertArrayNotHasKey('issuer', $terms['card']);
        $this->assertTrue($terms['card']['nfc']);
        $this->assertSame('Черноморский банк развития', $terms['wallet_bank']['name']);
        $this->assertSame('011', $terms['wallet_bank']['license']);
        $this->assertArrayNotHasKey('rate', $terms);
    }

    public function test_unrecognised_faq_answers_do_not_confirm_services_or_discard_prices(): void
    {
        $parser = app(AltynCardTerms::class);
        $terms = $parser->applyReference($parser->parse($this->card), str_replace(
            ['Да, карту USD', 'q-top-up-answer', 'по карте USD приходят', 'Страну и адрес'],
            ['Нет, карту USD', 'q-other-answer', 'по карте RUB приходят', 'Обновление'],
            $this->faq,
        ));
        $this->assertArrayNotHasKey('nfc', $terms['card']);
        $this->assertArrayNotHasKey('billing_path', $terms['card']);
        $this->assertArrayNotHasKey('confirmation', $terms['card']);
        $this->assertSame(['bps' => 0], $terms['topup']);
        $this->assertSame(299000, $terms['issue']['kopecks']);
    }

    public function test_verification_and_issuer_are_read_only_from_their_own_sections(): void
    {
        $parser = app(AltynCardTerms::class);
        $faq = str_replace(
            ['q-verification-answer', 'q-rub-card-answer', 'Страна выпуска</th>'],
            ['q-previous-verification-answer', 'q-previous-card-answer', 'Банк-эмитент</th><td>Другой банк</td></tr><tr><th>Страна выпуска</th>'],
            $this->faq,
        );
        $terms = $parser->applyReference($parser->parse($this->card), $faq);
        $this->assertArrayNotHasKey('verification', $terms);
        $this->assertArrayNotHasKey('rub_card', $terms);
        $this->assertSame('Другой банк', $terms['card']['issuer']);
    }

    public function test_incomplete_or_conflicting_conditions_keep_the_previous_online_snapshot(): void
    {
        $this->matchingMirror();
        Http::fakeSequence(AltynCardTerms::SOURCE)
            ->push($this->card)->push(str_replace('RUB', 'EUR', $this->card))
            ->push(str_replace('200 000', '15 000', $this->card))
            ->push($this->card)->push($this->card)->push($this->card)->push($this->card)->push($this->card);
        Http::fakeSequence(AltynCardTerms::REFERENCE)
            ->push($this->faq)->push(str_replace('2 990', '9 990', $this->faq))
            ->push(str_replace('0 %', '1 %', $this->faq))
            ->push(str_replace('Пополнение кошелька', 'Другой сбор', $this->faq))
            ->pushStatus(503)->push($this->faq);
        $parser = app(AltynCardTerms::class);
        $runner = app(ParserRunner::class);
        $this->assertSame('baseline', $runner->check($parser, 'schedule')['status']);
        $previous = app(AltynCardSnapshot::class)->latest();
        for ($i = 0; $i < 6; $i++) {
            $this->assertSame('failed', $runner->check($parser, 'schedule')['status']);
            $this->assertSame($previous, app(AltynCardSnapshot::class)->latest());
        }
        $this->travel(1)->day();
        $this->assertSame('unchanged', $runner->check($parser, 'schedule')['status']);
        $current = app(AltynCardSnapshot::class)->latest();
        $this->assertNotSame($previous['checked_on'], $current['checked_on']);
        $this->assertSame($previous['terms'], $current['terms']);
        $this->assertSame(1, DB::table('parser_runs')->whereNotNull('snapshot')->count());
    }

    public function test_local_checks_do_not_publish_terms_or_hide_a_change_on_the_website(): void
    {
        $other = str_replace('2990', '3200.50', $this->card);
        $faq = str_replace(['2&nbsp;990', '2 990', 'кошелька</th><td>0%'], ['3 200,50', '3 200,50', 'кошелька</th><td>0,75%'], $this->faq);
        Http::fakeSequence(AltynCardTerms::SOURCE)->push($this->card)->push($other);
        Http::fakeSequence(AltynCardTerms::REFERENCE)->push($this->faq)->push($faq);
        Http::fakeSequence(AltynCardTerms::SECONDARY_SOURCE)->push($this->card)->push($other);
        Http::fakeSequence(AltynCardTerms::SECONDARY_REFERENCE)->push($this->faq)->push($faq);
        $parser = app(AltynCardTerms::class);
        $runner = app(ParserRunner::class);
        $runner->check($parser, 'schedule');
        $this->assertNull($runner->check($parser, 'cli', $other, $faq)['error']);
        $this->assertSame(299000, app(AltynCardSnapshot::class)->latest()['terms']['issue']['kopecks']);
        $this->assertSame('changed', $runner->check($parser, 'admin')['status']);
        $terms = app(AltynCardSnapshot::class)->latest()['terms'];
        $this->assertSame(320050, $terms['issue']['kopecks']);
        $this->assertSame(75, $terms['topup']['bps']);
        $this->assertSame(['issue', 'topup'], json_decode(DB::table('parser_runs')->latest('id')->value('changed_keys'), true));
    }

    public function test_different_fees_and_missing_mirror_leave_confirmed_terms_in_place(): void
    {
        Http::fakeSequence(AltynCardTerms::SOURCE)->push($this->card)->push($this->card)->push($this->card);
        Http::fakeSequence(AltynCardTerms::REFERENCE)->push($this->faq)->push($this->faq)->push($this->faq);
        Http::fakeSequence(AltynCardTerms::SECONDARY_SOURCE)->push($this->card)->push($this->card)->pushStatus(503);
        Http::fakeSequence(AltynCardTerms::SECONDARY_REFERENCE)->push($this->faq)
            ->push(str_replace('кошелька</th><td>0%', 'кошелька</th><td>2%', $this->faq));
        $parser = app(AltynCardTerms::class);
        $runner = app(ParserRunner::class);
        $this->assertSame('baseline', $runner->check($parser, 'schedule')['status']);
        $original = app(AltynCardSnapshot::class)->latest();
        $this->travel(1)->day();
        $this->assertSame('failed', $runner->check($parser, 'schedule')['status']);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $this->get('/admin/page/parsers?history=altyn.card-terms')->assertOk()
            ->assertSeeText('Расхождение условий altyn.one / altyn.in')->assertSeeText('0,00% / 2,00%');
        $this->assertStringContainsString('altyn.in', $runner->check($parser, 'schedule')['error']);
        $this->assertSame($original, app(AltynCardSnapshot::class)->latest());
        $this->assertSame(1, DB::table('parser_runs')->whereNotNull('snapshot')->count());
    }

    public function test_warning_disappears_when_both_sites_adopt_the_limits_in_the_article(): void
    {
        $revised = str_replace('До 50\u00a0000 $ на одну операцию и до 200 000 $ в сутки.', '16 000 $ на одну операцию, дневного и месячного лимита нет.', $this->card);
        foreach ([AltynCardTerms::SOURCE, AltynCardTerms::SECONDARY_SOURCE] as $url) {
            Http::fakeSequence($url)->push($this->card)->push($revised);
        }
        foreach ([AltynCardTerms::REFERENCE, AltynCardTerms::SECONDARY_REFERENCE] as $url) {
            Http::fakeSequence($url)->push($this->faq)->push($this->faq);
        }
        $runner = app(ParserRunner::class);
        $parser = app(AltynCardTerms::class);
        $runner->check($parser, 'schedule');
        $this->get('/cards/altyn')->assertSeeText('Источники указывают разные лимиты');
        $result = $runner->check($parser, 'schedule');
        $this->assertSame('changed', $result['status']);
        $this->assertTrue($result['records']['article_limits']['agree']);
        $this->assertNull($result['records']['limits']['per_day_usd']);
        $this->get('/cards/altyn')->assertOk()->assertSeeText('16 000 $ на операцию')
            ->assertDontSeeText('Источники указывают разные лимиты')->assertDontSeeText('50 000 $');
    }

    public function test_legacy_online_snapshot_is_still_available_before_first_dual_check(): void
    {
        $parser = app(AltynCardTerms::class);
        $terms = $parser->applyReference($parser->parse(str_replace('altyn.one', 'altyn.in', $this->card)), $this->faq);
        DB::table('parser_runs')->insert([
            'parser_key' => $parser->key(), 'product_slug' => 'altyn', 'origin' => 'admin', 'status' => 'baseline',
            'source_url' => AltynCardTerms::SECONDARY_SOURCE, 'reference_url' => AltynCardTerms::SECONDARY_REFERENCE,
            'snapshot' => json_encode($terms, JSON_THROW_ON_ERROR), 'checked_at' => now(),
        ]);
        app(CardSynchronizer::class)->sync();
        $this->assertSame($terms, app(AltynCardSnapshot::class)->latest()['terms']);
        $this->get('/cards/altyn')->assertOk()->assertSeeText('2 990 ₽')->assertDontSeeText('совпали на обоих доменах');
    }
}
