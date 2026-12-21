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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Laratesto\Attribute\RefreshDatabase;
use LogicException;
use Mockery;
use Testo\Assert;
use Testo\Test;
use Tests\Fixtures\Cards\Providers\OrbitPay;
use Tests\TestCase;

#[RefreshDatabase]
class CardRegistryTest extends TestCase
{
    #[Test]
    public function test_providers_are_discovered_without_database_records(): void
    {
        $providers = app(CardRegistry::class)->all();

        foreach ([
            Altyn::class => ['altyn'],
            Kartli::class => ['kartli-basic', 'kartli-travel', 'kartli-premium'],
            Zarub::class => ['zarub'],
            Pipl::class => ['pipl'],
        ] as $class => $slugs) {
            Assert::same($providers[$class::slug()], $class);
            Assert::true(is_subclass_of($class, CardContract::class));
            $data = $class::initialData();
            Assert::notBlank($data['profile']['description']);
            Assert::same(array_column($data['plans'], 'id'), $slugs);
        }
        $this->assertDatabaseCount('card_providers', 0);
    }

    #[Test]
    public function test_one_provider_file_can_add_a_service_to_an_existing_catalog_and_calculators(): void
    {
        $this->withoutVite();
        $this->seed(CardSeeder::class);
        $registry = new CardRegistry(__DIR__.'/../Fixtures/Cards/Providers', 'Tests\\Fixtures\\Cards\\Providers');
        $this->app()->instance(CardRegistry::class, $registry);
        Assert::same($registry->all(), ['orbit-pay' => OrbitPay::class]);
        $this->page('/cards/orbit-pay')->assertNotFound();

        app(CardSynchronizer::class)->sync();
        $this->assertDatabaseCount('card_providers', 5);
        $this->assertDatabaseCount('card_plans', 7);
        $this->page('/cards')->assertOk()->assertSee(route('cards.show', 'orbit-pay'));
        $this->page('/cards/orbit-pay')->assertOk()->assertSeeText('Orbit Pay')->assertSeeText('Basic')
            ->assertSeeText('Перевод по СБП')->assertSeeText('1 350 ₽')->assertSeeText('91,25 ₽/$');
        foreach (['/', '/find', '/tools'] as $path) {
            $plans = $this->page($path)->assertOk()->cardPlans();
            $plan = collect($plans)->sole('id', 'orbit-pay-basic');
            Assert::same($plan['service'], 'orbit-pay');
            Assert::same($plan['purchasePercent'], 0.75);
            Assert::same($plan['rate'], 91.25);
        }

        DB::table('card_plans')->where('slug', 'orbit-pay-basic')->update(['is_published' => false]);
        $this->seed(CardSeeder::class);
        $this->assertDatabaseCount('card_plans', 7);
        $this->page('/cards/orbit-pay')->assertNotFound();
        $this->page('/find')->assertViewHas('cardPlans', []);
    }

    #[Test]
    public function test_individual_parser_check_syncs_a_new_provider_by_slug_without_manual_registration(): void
    {
        $this->withoutVite();
        $this->seed(CardSeeder::class);
        $registry = new CardRegistry(__DIR__.'/../Fixtures/Cards/Providers', 'Tests\\Fixtures\\Cards\\Providers');
        $this->app()->instance(CardRegistry::class, $registry);
        /** @var Parser $parser */
        $parser = Mockery::mock(Parser::class, [
            'key' => 'orbit-pay.terms',
            'productSlug' => 'orbit-pay',
            'sourceUrl' => 'https://orbit.example/terms',
            'parse' => ['issue' => ['kopecks' => 145_000]],
        ]);
        Http::fakeSequence('https://orbit.example/terms')->push(['amount' => 1450])->push(['amount' => 1450]);

        $runner = app(ParserRunner::class);
        $runner->check($parser, 'cli', '{"amount":1450}');
        $this->assertDatabaseMissing('card_providers', ['slug' => 'orbit-pay']);
        Assert::same($runner->check($parser, 'schedule')['status'], 'baseline');
        $this->page('/cards/orbit-pay')->assertOk()->assertSeeText('1 450 ₽');
        Assert::same($runner->check($parser, 'schedule')['status'], 'unchanged');
        $id = DB::table('card_plans')->where('slug', 'orbit-pay-basic')->soleValue('id');
        Assert::same(DB::table('card_fees')->where(['card_plan_id' => $id, 'operation' => 'issue'])->count(), 2);
        Http::assertSentCount(2);
    }

    #[Test]
    public function test_duplicate_slugs_are_reported_and_neither_class_is_selected(): void
    {
        Exceptions::fake();
        $registry = new CardRegistry(__DIR__.'/../Fixtures/Cards', 'Tests\\Fixtures\\Cards');

        Assert::array($registry->all())->doesNotHaveKeys('orbit-pay');
        Exceptions::assertReported(static fn (LogicException $exception): bool => str_contains($exception->getMessage(), 'orbit-pay'));
    }
}
