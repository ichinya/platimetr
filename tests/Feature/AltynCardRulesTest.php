<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Parsers\Cards\AltynCardRules;
use App\Parsers\Cards\AltynCardSnapshot;
use App\Parsers\ParserRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use MoonShine\Laravel\Models\MoonshineUser;
use Tests\TestCase;

class AltynCardRulesTest extends TestCase
{
    use RefreshDatabase;

    private string $document;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->document = file_get_contents(__DIR__.'/../Fixtures/altyn-rules.html');
    }

    public function test_admin_checks_rules_independently_and_public_pages_explain_the_restrictions(): void
    {
        Http::fake([AltynCardRules::SOURCE => Http::response($this->document)]);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $this->post('/admin/parsers/altyn.card-rules/check')->assertRedirect('/admin/page/parsers?history=altyn.card-rules');
        $this->get('/admin/page/parsers?history=altyn.card-rules')->assertOk()
            ->assertSeeText('Пробный период')->assertSeeText('Авторизация на 0 $')->assertSeeText('Запрос отклоняется')
            ->assertSee(AltynCardRules::SOURCE)->assertDontSee('/admin/parsers/altyn.card-rules/sync');
        $this->get('/cards/altyn')->assertOk()->assertSeeText('Не поддерживается')
            ->assertSeeText('Запрос отклоняется')->assertSeeText('Перевыпуск')->assertSee(AltynCardRules::SOURCE);
        $rules = app(AltynCardSnapshot::class)->rules();
        $this->assertFalse($rules['terms']['subscriptions']['free_trial']);
        $this->assertFalse($rules['terms']['subscriptions']['zero_authorization']);
        $this->assertTrue($rules['terms']['exchange']['rub_usd_set_by_service']);
        $this->get('/tools')->assertViewHas('altynRules', $rules);
        $this->get('/find')->assertViewHas('altynRules', $rules);
        $this->get('/cards/kartli')->assertDontSeeText('Запрос отклоняется');
        Http::assertSentCount(1);
    }

    public function test_unknown_edits_and_outages_preserve_the_last_confirmed_rules_and_local_checks_stay_private(): void
    {
        $other = str_replace('н&#x435;</p>', '</p>', $this->document);
        Http::fakeSequence(AltynCardRules::SOURCE)->push($this->document)->push($this->document)
            ->push('<html></html>')->push(str_replace('активируются', 'проверяются', $this->document))
            ->pushStatus(503)->push($other);
        $parser = app(AltynCardRules::class);
        $runner = app(ParserRunner::class);
        $snapshots = app(AltynCardSnapshot::class);
        $runner->check($parser, 'cli', $other);
        $this->assertNull($snapshots->rules());
        $this->assertSame('baseline', $runner->check($parser, 'schedule')['status']);
        $this->travel(1)->day();
        $this->assertSame('unchanged', $runner->check($parser, 'schedule')['status']);
        $verified = $snapshots->rules();
        $this->assertFalse($verified['terms']['subscriptions']['zero_authorization']);
        $this->travel(1)->day();
        foreach (['приложение', '9.2', '503'] as $problem) {
            $result = $runner->check($parser, 'admin');
            $this->assertSame('failed', $result['status']);
            $this->assertStringContainsString($problem, $result['error']);
            $this->assertSame($verified, $snapshots->rules());
        }
        $this->assertSame('changed', $runner->check($parser, 'schedule')['status']);
        $this->assertTrue($snapshots->rules()['terms']['subscriptions']['free_trial']);
        $this->get('/cards/altyn')->assertOk()->assertDontSeeText('Запрос отклоняется');
        $this->assertStringContainsString('subscriptions', DB::table('parser_runs')->latest('id')->value('changed_keys'));
        Http::assertSentCount(6);
    }
}
