<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Cards\Data\AltynRulesData;
use App\Parsers\Cards\AltynRules;
use App\Parsers\ParserRunner;
use App\Parsers\Support\ParserHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laratesto\Attribute\RefreshDatabase;
use MoonShine\Laravel\Models\MoonshineUser;
use Testo\Assert;
use Testo\Test;
use Tests\TestCase;

#[RefreshDatabase]
class AltynCardRulesTest extends TestCase
{
    private string $document;

    protected function setUpLaravel(): void
    {
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->document = $this->fixture('altyn-rules.html');
    }

    #[Test]
    public function test_parser_returns_typed_rules_and_preserves_the_snapshot_format(): void
    {
        $parser = app(AltynRules::class);
        $rules = $parser->parse($this->document);
        Assert::true($rules->reissuePaidUnlessIncluded);
        Assert::true($rules->issuerCanChangeLimits);
        Assert::true($rules->rubUsdSetByService);
        Assert::false($rules->freeTrial);
        Assert::false($rules->zeroAuthorization);
        Assert::same(strlen($rules->appendixFingerprint), 64);

        $records = $rules->toRecords();
        Assert::same($records, [
            'reissue' => ['paid_unless_included' => true],
            'limits' => ['issuer_can_change' => true],
            'exchange' => ['rub_usd_set_by_service' => true],
            'subscriptions' => ['free_trial' => false, 'zero_authorization' => false],
            'appendix' => ['fingerprint' => $rules->appendixFingerprint],
        ]);
        Assert::same(AltynRulesData::fromRecords($records)->toRecords(), $records);

        $updated = $parser->parse(str_replace('н&#x435;</p>', '</p>', $this->document));
        Assert::true($updated->freeTrial);
        Assert::true($updated->zeroAuthorization);
        Assert::false($updated->appendixFingerprint === $rules->appendixFingerprint);
    }

    #[Test]
    public function test_admin_checks_rules_independently_and_public_pages_explain_the_restrictions(): void
    {
        Http::fake([AltynRules::SOURCE => Http::response($this->document)]);
        $this->actingAs(MoonshineUser::factory()->create(), 'moonshine');
        $this->post('/admin/parsers/altyn.card-rules/check')->assertRedirect('/admin/page/parsers?history=altyn.card-rules');
        $this->page('/admin/page/parsers?history=altyn.card-rules')->assertOk()
            ->assertSeeText('Пробный период')->assertSeeText('Авторизация на 0 $')->assertSeeText('Запрос отклоняется')
            ->assertSee(AltynRules::SOURCE)->assertDontSee('/admin/parsers/altyn.card-rules/sync');
        $this->page('/cards/altyn')->assertOk()->assertSeeText('Не поддерживается')
            ->assertSeeText('Запрос отклоняется')->assertSeeText('Перевыпуск')->assertSee(AltynRules::SOURCE);
        $rules = ParserHistory::latestSnapshot(app(AltynRules::class)) ?? throw new \LogicException('Missing card rules');
        Assert::false($rules['terms']['subscriptions']['free_trial']);
        Assert::false($rules['terms']['subscriptions']['zero_authorization']);
        Assert::true($rules['terms']['exchange']['rub_usd_set_by_service']);
        $rules['terms'] = app(AltynRules::class)->parse($this->document);
        $this->page('/tools')->assertViewHas('altynRules', $rules);
        $response = $this->page('/find')->assertViewHas('altynRules', $rules);
        /** @var array{freeTrial:bool,zeroAuthorization:bool,subscriptionWarning:string,rulesUrl:string} $card */
        $card = collect($response->cardPlans())->sole('id', 'altyn');
        Assert::false($card['freeTrial']);
        Assert::false($card['zeroAuthorization']);
        Assert::true(str_contains($card['subscriptionWarning'], 'пробный период'));
        Assert::true(str_contains($card['subscriptionWarning'], 'на 0 $'));
        Assert::same($card['rulesUrl'], AltynRules::SOURCE.'?altyn=aIklu6l');
        $this->page('/cards/kartli')->assertDontSeeText('Запрос отклоняется');
        Http::assertSentCount(1);
    }

    #[Test]
    public function test_unknown_edits_and_outages_preserve_the_last_confirmed_rules_and_local_checks_stay_private(): void
    {
        $other = str_replace('н&#x435;</p>', '</p>', $this->document);
        Http::fakeSequence(AltynRules::SOURCE)->push($this->document)->push($this->document)
            ->push('<html></html>')->push(str_replace('активируются', 'проверяются', $this->document))
            ->pushStatus(503)->push($other);
        $parser = app(AltynRules::class);
        $runner = app(ParserRunner::class);
        $runner->check($parser, 'cli', $other);
        Assert::null(ParserHistory::latestSnapshot(app(AltynRules::class)));
        Assert::same($runner->check($parser, 'schedule')['status'], 'baseline');
        $this->travel(1)->day();
        Assert::same($runner->check($parser, 'schedule')['status'], 'unchanged');
        $verified = ParserHistory::latestSnapshot(app(AltynRules::class)) ?? throw new \LogicException('Missing card rules');
        Assert::false($verified['terms']['subscriptions']['zero_authorization']);
        $this->travel(1)->day();
        foreach (['приложение', '9.2', '503'] as $problem) {
            $result = $runner->check($parser, 'admin');
            Assert::same($result['status'], 'failed');
            Assert::string($result['error'])->contains($problem);
            Assert::same(ParserHistory::latestSnapshot(app(AltynRules::class)), $verified);
        }
        Assert::same($runner->check($parser, 'schedule')['status'], 'changed');
        Assert::true(ParserHistory::latestSnapshot(app(AltynRules::class))['terms']['subscriptions']['free_trial'] ?? null);
        $this->page('/cards/altyn')->assertOk()->assertDontSeeText('Запрос отклоняется');
        Assert::string(DB::table('parser_runs')->latest('id')->value('changed_keys'))->contains('subscriptions');
        Http::assertSentCount(6);
    }
}
