<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Pricing\TaxRegions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use UnexpectedValueException;

class TaxRegionsTest extends TestCase
{
    use RefreshDatabase;

    private const array REGION = ['code' => 'SG', 'slug' => 'singapore', 'name' => 'Сингапур', 'currency' => 'SGD'];

    /** @return array<string,array{int|float|string}> */
    public static function invalidRates(): array
    {
        return [
            'negative' => [-0.001],
            'above 100 before rounding' => [100.00001],
            'non-numeric' => ['unknown'],
        ];
    }

    #[DataProvider('invalidRates')]
    public function test_invalid_tax_rate_rolls_back_the_whole_import(int|float|string $invalid): void
    {
        $other = ['code' => 'DE', 'slug' => 'germany', 'name' => 'Германия', 'currency' => 'EUR'];
        File::partialMock()->shouldReceive('json')->with(resource_path('js/pricing/tax-regions.json'), JSON_THROW_ON_ERROR)
            ->andReturn([self::REGION + ['rate' => 9]], [self::REGION + ['rate' => 10], $other + ['rate' => $invalid]]);
        $regions = new TaxRegions;
        $regions->sync();
        $this->travel(1)->day();

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('Ставка налога для DE');
        try {
            $regions->sync();
        } finally {
            $this->assertDatabaseCount('tax_regions', 1);
            $this->assertDatabaseCount('tax_rates', 1);
            $this->assertDatabaseHas('tax_rates', ['country' => 'SG', 'rate_ppm' => 90_000, 'effective_to' => null]);
        }
    }

    public function test_rate_cannot_be_closed_at_its_start_time(): void
    {
        $this->freezeTime();
        File::partialMock()->shouldReceive('json')->andReturn([self::REGION + ['rate' => 9]], [self::REGION + ['rate' => 10]]);
        $regions = new TaxRegions;
        $regions->sync();

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('Дата окончания ставки');
        try {
            $regions->sync();
        } finally {
            $this->assertDatabaseCount('tax_rates', 1);
            $this->assertDatabaseHas('tax_rates', ['rate_ppm' => 90_000, 'effective_to' => null]);
        }
    }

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
        $this->assertSame([0, 1_000_000], $rates->pluck('rate_ppm')->all());
        $this->assertSame($rates[0]->effective_to, $rates[1]->effective_from);
        $this->assertGreaterThan($rates[1]->effective_from, $rates[1]->effective_to);
    }
}
