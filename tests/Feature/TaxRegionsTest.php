<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Cards\CardSynchronizer;
use App\Domains\Pricing\TaxRegions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Laratesto\Attribute\RefreshDatabase;
use Testo\Assert;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;
use Tests\TestCase;
use UnexpectedValueException;

#[RefreshDatabase]
class TaxRegionsTest extends TestCase
{
    private const array REGION = ['code' => 'SG', 'slug' => 'singapore', 'name' => 'Сингапур', 'currency' => 'SGD'];

    /** @return array<string,array{int|float|string}> */
    public static function invalidRates(): array
    {
        return [
            'negative' => [-0.001],
            'above 100 before rounding' => [100.000_01],
            'non-numeric' => ['unknown'],
        ];
    }

    #[Test]
    public function test_calculators_use_effective_database_rates_including_zero_without_reimporting_the_reference(): void
    {
        $this->withoutVite();
        Carbon::setTestNow(now());
        app(TaxRegions::class)->sync();
        DB::table('tax_rates')->where('country', 'SG')->update(['rate_ppm' => 87_654]);
        DB::table('tax_rates')->where('country', 'GB')->update(['effective_from' => now()->addDay()]);
        DB::table('tax_rates')->where('country', 'DE')->update(['effective_from' => now()->subDay(), 'effective_to' => now()]);
        app(CardSynchronizer::class)->sync();
        $rates = array_column(TaxRegions::all(), 'rate', 'code');
        Assert::same($rates['SG'], 8.7654);
        Assert::same($rates['US-OR'], 0);
        Assert::array($rates)->doesNotHaveKeys('GB', 'DE');
        foreach (['/', '/find', '/tools'] as $path) {
            $this->page($path)->assertOk()->assertSee('data-tax-regions=', false)
                ->assertSee('8.7654')->assertDontSee('data-altyn=', false);
        }
    }

    #[Test]
    #[DataProvider('invalidRates')]
    public function test_invalid_tax_rate_rolls_back_the_whole_import(int|float|string $invalid): void
    {
        $other = ['code' => 'DE', 'slug' => 'germany', 'name' => 'Германия', 'currency' => 'EUR'];
        File::partialMock()->shouldReceive('json')->with(resource_path('js/pricing/tax-regions.json'), JSON_THROW_ON_ERROR)
            ->andReturn([self::REGION + ['rate' => 9]], [self::REGION + ['rate' => 10], $other + ['rate' => $invalid]]);
        $regions = new TaxRegions;
        $regions->sync();
        $this->travel(1)->day();

        Expect::exception(UnexpectedValueException::class)->withMessageContaining('Ставка налога для DE');
        try {
            $regions->sync();
        } finally {
            $this->assertDatabaseCount('tax_regions', 1);
            $this->assertDatabaseCount('tax_rates', 1);
            $this->assertDatabaseHas('tax_rates', ['country' => 'SG', 'rate_ppm' => 90_000, 'effective_to' => null]);
        }
    }

    #[Test]
    public function test_rate_cannot_be_closed_at_its_start_time(): void
    {
        Carbon::setTestNow(now());
        File::partialMock()->shouldReceive('json')->andReturn([self::REGION + ['rate' => 9]], [self::REGION + ['rate' => 10]]);
        $regions = new TaxRegions;
        $regions->sync();

        Expect::exception(UnexpectedValueException::class)->withMessageContaining('Дата окончания ставки');
        try {
            $regions->sync();
        } finally {
            $this->assertDatabaseCount('tax_rates', 1);
            $this->assertDatabaseHas('tax_rates', ['rate_ppm' => 90_000, 'effective_to' => null]);
        }
    }

    #[Test]
    public function test_zero_and_full_rates_have_consecutive_periods_and_unknown_rate_ends_the_last_one(): void
    {
        File::partialMock()->shouldReceive('json')->andReturn(
            [self::REGION + ['rate' => 0]], [self::REGION + ['rate' => 100]], [self::REGION + ['rate' => null]],
        );
        $regions = new TaxRegions;
        $regions->sync();
        $this->travel(1)->day();
        $regions->sync();
        $this->travel(1)->day();
        $regions->sync();

        $rates = DB::table('tax_rates')->orderBy('effective_from')->get();
        Assert::same($rates->pluck('rate_ppm')->all(), [0, 1_000_000]);
        Assert::same($rates[1]->effective_from, $rates[0]->effective_to);
        Assert::true($rates[1]->effective_to > $rates[1]->effective_from);
    }
}
