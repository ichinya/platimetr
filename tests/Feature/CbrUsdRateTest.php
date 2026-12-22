<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Cards\Providers\Altyn as AltynCard;
use App\Parsers\ParserRunner;
use App\Parsers\Rates\CbrRateSnapshot;
use App\Parsers\Rates\CbrUsdRate;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laratesto\Attribute\RefreshDatabase;
use MoonShine\Laravel\Models\MoonshineUser;
use Testo\Assert;
use Testo\Test;
use Tests\TestCase;

#[RefreshDatabase]
class CbrUsdRateTest extends TestCase
{
    private string $xml;

    protected function setUpLaravel(): void
    {
        $this->withoutVite();
        Carbon::setTestNow(Carbon::parse('2026-12-18 21:15:00', 'UTC'));
        $this->xml = $this->fixture('cbr-usd.xml');
        Http::preventStrayRequests();
    }

    #[Test]
    public function test_both_calculators_and_the_admin_use_the_same_estimated_altyn_rate(): void
    {
        Http::fake([CbrUsdRate::SOURCE.'*' => Http::response($this->xml)]);
        $this->page('/find')->assertViewHas('altynRate', null);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $this->post('/admin/parsers/cbr.usd/check')->assertRedirect('/admin/page/parsers?history=cbr.usd');
        Http::assertSent(static fn (Request $request): bool => $request->url() === CbrUsdRate::SOURCE.'?date_req=19/12/2026'
            && $request->hasHeader('Accept', 'application/xml'));
        $this->page('/admin/page/parsers?history=cbr.usd')->assertOk()->assertSeeText('USD / RUB')
            ->assertSeeText('83,4458 ₽/$')->assertSeeText('Примерный курс Алтына')->assertSeeText('≈ 86,37 ₽/$')
            ->assertDontSeeText('3,5%');
        $this->assertDatabaseCount('card_plans', 1);
        $response = $this->page('/find')->assertOk();
        $quote = $response->altynRate();
        $card = collect($response->cardPlans())->sole('id', 'altyn');
        Assert::true($card['rateIsEstimated']);
        Assert::same($card['rate'], 86.37);
        Assert::same($card['rateLabel'], 'примерный курс на 19.12.2026');
        Assert::false($card['availableForCalculator']);
        $rates = $response->exchangeRates();
        Assert::same($quote['cbr_units'], 834_458);
        Assert::same($rates['SGD']['rub_ten_thousandths'], 641_496);
        Assert::same($rates['SEK']['rub_ten_thousandths'], 788_485);
        Assert::same($rates['SEK']['nominal'], 10);
        Assert::array($quote)->doesNotHaveKeys('markup_percent');
        Assert::same($quote['kopecks'], 8637);
        Assert::same($quote['effective_on'], '19.12.2026');
        $this->page('/tools')->assertOk()->assertViewHas('altynRate', $quote)->assertViewHas('exchangeRates', $rates);
        Http::assertSentCount(1);
    }

    #[Test]
    public function test_repeated_weekend_quote_and_errors_preserve_the_last_online_rate(): void
    {
        Http::fakeSequence(CbrUsdRate::SOURCE.'*')
            ->push($this->xml)->push($this->xml)->pushStatus(503)
            ->push(str_replace(['19.12.2026', '83,4458'], ['22.12.2026', '83,2852'], $this->xml));
        $runner = app(ParserRunner::class);
        $parser = app(CbrUsdRate::class);
        Assert::same($runner->check($parser, 'schedule')['status'], 'baseline');
        $this->travel(1)->day();
        Assert::same($runner->check($parser, 'schedule')['status'], 'unchanged');
        Assert::null(DB::table('parser_runs')->latest('id')->value('snapshot'));
        $runner->check($parser, 'cli', str_replace('83,4458', '95,0000', $this->xml));
        Assert::same($runner->check($parser, 'schedule')['status'], 'failed');
        Assert::same(AltynCard::rateEstimate(CbrRateSnapshot::latestRates())['effective_on'] ?? null, '19.12.2026');
        Assert::same(AltynCard::rateEstimate(CbrRateSnapshot::latestRates())['kopecks'] ?? null, 8637);
        $this->travel(2)->days();
        Assert::same($runner->check($parser, 'schedule')['status'], 'changed');
        Assert::same(AltynCard::rateEstimate(CbrRateSnapshot::latestRates())['kopecks'] ?? null, 8621);
    }

    #[Test]
    public function test_invalid_or_future_quotes_do_not_produce_an_estimate(): void
    {
        $invalid = [
            '<html>Unavailable</html>', '<ValCurs>', str_replace('USD', 'EUR', $this->xml),
            str_replace('>1</Nominal>', '>10</Nominal>', $this->xml),
            str_replace('19.12.2026', '20.12.2026', $this->xml),
            str_replace('19.12.2026', '31.11.2026', $this->xml),
            str_replace('83,4458', '0,0000', $this->xml),
            str_replace('<Value>83,4458', '<Value>83,4459', $this->xml),
            str_replace('83,4458', '83e1', $this->xml),
            str_replace('7,88485', '7,88486', $this->xml),
            str_replace('>702<', '>840<', $this->xml),
            str_replace('>10</Nominal>', '>0</Nominal>', $this->xml),
            str_replace('</ValCurs>', '<Valute><CharCode>USD</CharCode></Valute></ValCurs>', $this->xml),
        ];
        $sequence = Http::fakeSequence(CbrUsdRate::SOURCE.'*');
        foreach ($invalid as $xml) {
            $sequence->push($xml);
            $result = app(ParserRunner::class)->check(app(CbrUsdRate::class), 'schedule');
            Assert::same($result['status'], 'failed');
        }
        Assert::null(AltynCard::rateEstimate(CbrRateSnapshot::latestRates()));
    }
}
