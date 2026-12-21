<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Cards\CardContract;
use App\Domains\Cards\CardRegistry;
use App\Domains\Cards\CardSynchronizer;
use App\Domains\Cards\Providers\Altyn;
use App\Domains\Cards\Providers\Kartli;
use App\Domains\Cards\Providers\Pipl;
use App\Domains\Cards\Providers\Zarub;
use App\Parsers\Contracts\Parser;
use App\Parsers\ParserRunner;
use Database\Seeders\CardSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use LogicException;
use Tests\Fixtures\Cards\Providers\OrbitPay;
use Tests\TestCase;

class CardRegistryTest extends TestCase
{
    use RefreshDatabase;

    public function test_providers_are_discovered_without_database_records(): void
    {
        $providers = app(CardRegistry::class)->all();

        foreach ([
            Altyn::class => ['altyn'],
            Kartli::class => ['kartli-basic', 'kartli-travel', 'kartli-premium'],
            Zarub::class => ['zarub'],
            Pipl::class => ['pipl'],
        ] as $class => $slugs) {
            $this->assertSame($class, $providers[$class::slug()]);
            $this->assertTrue(is_subclass_of($class, CardContract::class));
            $data = $class::initialData();
            $this->assertNotEmpty($data['profile']['description']);
            $this->assertSame($slugs, array_column($data['plans'], 'id'));
        }
        $this->assertDatabaseCount('card_providers', 0);
    }

    public function test_one_provider_file_can_add_a_service_to_an_existing_catalog_and_calculators(): void
    {
        $this->withoutVite();
        $this->seed(CardSeeder::class);
        $registry = new CardRegistry(__DIR__.'/../Fixtures/Cards/Providers', 'Tests\\Fixtures\\Cards\\Providers');
        $this->app->instance(CardRegistry::class, $registry);
        $this->assertSame(['orbit-pay' => OrbitPay::class], $registry->all());
        $this->get('/cards/orbit-pay')->assertNotFound();

        app(CardSynchronizer::class)->sync();
        $this->assertDatabaseCount('card_providers', 5);
        $this->assertDatabaseCount('card_plans', 7);
        $this->get('/cards')->assertOk()->assertSee(route('cards.show', 'orbit-pay'));
        $this->get('/cards/orbit-pay')->assertOk()->assertSeeText('Orbit Pay')->assertSeeText('Basic')
            ->assertSeeText('Перевод по СБП')->assertSeeText('1 350 ₽')->assertSeeText('91,25 ₽/$');
        foreach (['/', '/find', '/tools'] as $path) {
            $plans = $this->get($path)->assertOk()->viewData('cardPlans');
            $plan = collect($plans)->sole('id', 'orbit-pay-basic');
            $this->assertSame('orbit-pay', $plan['service']);
            $this->assertSame(0.75, $plan['purchasePercent']);
            $this->assertSame(91.25, $plan['rate']);
        }

        DB::table('card_plans')->where('slug', 'orbit-pay-basic')->update(['is_published' => false]);
        $this->seed(CardSeeder::class);
        $this->assertDatabaseCount('card_plans', 7);
        $this->get('/cards/orbit-pay')->assertNotFound();
        $this->get('/find')->assertViewHas('cardPlans', []);
    }

    public function test_individual_parser_check_syncs_a_new_provider_by_slug_without_manual_registration(): void
    {
        $this->withoutVite();
        $this->seed(CardSeeder::class);
        $registry = new CardRegistry(__DIR__.'/../Fixtures/Cards/Providers', 'Tests\\Fixtures\\Cards\\Providers');
        $this->app->instance(CardRegistry::class, $registry);
        $parser = $this->createStub(Parser::class);
        $parser->method('key')->willReturn('orbit-pay.terms');
        $parser->method('productSlug')->willReturn('orbit-pay');
        $parser->method('sourceUrl')->willReturn('https://orbit.example/terms');
        $parser->method('parse')->willReturn(['issue' => ['kopecks' => 145000]]);
        Http::fakeSequence('https://orbit.example/terms')->push(['amount' => 1450])->push(['amount' => 1450]);

        $runner = app(ParserRunner::class);
        $runner->check($parser, 'cli', '{"amount":1450}');
        $this->assertDatabaseMissing('card_providers', ['slug' => 'orbit-pay']);
        $this->assertSame('baseline', $runner->check($parser, 'schedule')['status']);
        $this->get('/cards/orbit-pay')->assertOk()->assertSeeText('1 450 ₽');
        $this->assertSame('unchanged', $runner->check($parser, 'schedule')['status']);
        $id = DB::table('card_plans')->where('slug', 'orbit-pay-basic')->soleValue('id');
        $this->assertSame(2, DB::table('card_fees')->where(['card_plan_id' => $id, 'operation' => 'issue'])->count());
        Http::assertSentCount(2);
    }

    public function test_duplicate_slugs_are_reported_and_neither_class_is_selected(): void
    {
        Exceptions::fake();
        $registry = new CardRegistry(__DIR__.'/../Fixtures/Cards', 'Tests\\Fixtures\\Cards');

        $this->assertArrayNotHasKey('orbit-pay', $registry->all());
        Exceptions::assertReported(static fn (LogicException $exception): bool => str_contains($exception->getMessage(), 'orbit-pay'));
    }
}
