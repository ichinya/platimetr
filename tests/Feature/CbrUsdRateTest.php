<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Parsers\Cards\AltynCardSnapshot;
use App\Parsers\ParserRunner;
use App\Parsers\Rates\CbrUsdRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use MoonShine\Laravel\Models\MoonshineUser;
use Tests\TestCase;

class CbrUsdRateTest extends TestCase
{
    use RefreshDatabase;

    private string $xml;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-12-18 21:15:00', 'UTC'));
        $this->xml = file_get_contents(__DIR__.'/../Fixtures/cbr-usd.xml');
        Http::preventStrayRequests();
    }

    public function test_both_calculators_and_the_admin_use_the_same_estimated_altyn_rate(): void
    {
        Http::fake([CbrUsdRate::SOURCE.'*' => Http::response($this->xml)]);
        $this->get('/find')->assertViewHas('altynRate', null);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $this->post('/admin/parsers/cbr.usd/check')->assertRedirect('/admin/page/parsers?history=cbr.usd');
        Http::assertSent(fn (Request $request): bool => $request->url() === CbrUsdRate::SOURCE.'?date_req=19/12/2026'
            && $request->hasHeader('Accept', 'application/xml'));
        $this->get('/admin/page/parsers?history=cbr.usd')->assertOk()->assertSeeText('USD / RUB')
            ->assertSeeText('83,4458 ₽/$')->assertSeeText('Примерный курс Алтына')->assertSeeText('≈ 86,32 ₽/$')
            ->assertDontSeeText('3,45%');
        $response = $this->get('/find')->assertOk();
        $quote = $response->viewData('altynRate');
        $rates = $response->viewData('exchangeRates');
        $this->assertSame(834458, $quote['cbr_units']);
        $this->assertSame(641496, $rates['SGD']['rub_ten_thousandths']);
        $this->assertSame(788485, $rates['SEK']['rub_ten_thousandths']);
        $this->assertSame(10, $rates['SEK']['nominal']);
        $this->assertArrayNotHasKey('markup_percent', $quote);
        $this->assertSame(8632, $quote['kopecks']);
        $this->assertSame('19.12.2026', $quote['effective_on']);
        $this->get('/tools')->assertOk()->assertViewHas('altynRate', $quote)->assertViewHas('exchangeRates', $rates);
        Http::assertSentCount(1);
    }

    public function test_repeated_weekend_quote_and_errors_preserve_the_last_online_rate(): void
    {
        Http::fakeSequence(CbrUsdRate::SOURCE.'*')
            ->push($this->xml)->push($this->xml)->pushStatus(503)
            ->push(str_replace(['19.12.2026', '83,4458'], ['22.12.2026', '83,2852'], $this->xml));
        $runner = app(ParserRunner::class);
        $parser = app(CbrUsdRate::class);
        $card = app(AltynCardSnapshot::class);
        $this->assertSame('baseline', $runner->check($parser, 'schedule')['status']);
        $this->travel(1)->day();
        $this->assertSame('unchanged', $runner->check($parser, 'schedule')['status']);
        $this->assertNull(DB::table('parser_runs')->latest('id')->value('snapshot'));
        $runner->check($parser, 'cli', str_replace('83,4458', '95,0000', $this->xml));
        $this->assertSame('failed', $runner->check($parser, 'schedule')['status']);
        $this->assertSame('19.12.2026', $card->rateEstimate()['effective_on']);
        $this->assertSame(8632, $card->rateEstimate()['kopecks']);
        $this->travel(2)->days();
        $this->assertSame('changed', $runner->check($parser, 'schedule')['status']);
        $this->assertSame(8616, $card->rateEstimate()['kopecks']);
    }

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
            $this->assertSame('failed', $result['status']);
        }
        $this->assertNull(app(AltynCardSnapshot::class)->rateEstimate());
    }
}
