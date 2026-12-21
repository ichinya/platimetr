<?php

declare(strict_types=1);

namespace App\Domains\Pricing;

use App\Models\Source;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use UnexpectedValueException;

final class TaxRegions
{
    /** @return list<array{code:string,slug:string,name:string,currency:string,rate?:int|float|null,aliases?:list<string>}> */
    public static function all(): array
    {
        /** @var list<array{code:string,slug:string,name:string,currency:string,rate?:int|float|null,aliases?:list<string>}> */
        return File::json(resource_path('js/pricing/tax-regions.json'), JSON_THROW_ON_ERROR);
    }

    public function sync(): void
    {
        $regions = self::all();
        DB::transaction(function () use ($regions): void {
            $source = Source::firstOrCreate(['name' => 'Справочник налоговых ставок · tax-regions.json']);
            foreach ($regions as $region) {
                $this->syncRegion($region, $source->id);
            }
        });
    }

    /** @param array{code:string,slug:string,name:string,currency:string,rate?:mixed,...} $region */
    private function syncRegion(array $region, int $sourceId): void
    {
        Currency::validate($region['currency']);
        $percent = $region['rate'] ?? null;
        if ($percent !== null && ((! is_int($percent) && ! is_float($percent)) || ! is_finite($percent) || $percent < 0 || $percent > 100)) {
            throw new UnexpectedValueException("Ставка налога для {$region['code']} должна быть числом от 0 до 100%.");
        }

        [$country, $subdivision] = array_pad(explode('-', $region['code'], 2), 2, '');
        $key = compact('country', 'subdivision');
        DB::table('tax_regions')->updateOrInsert($key, [
            'slug' => $region['slug'], 'name' => $region['name'], 'currency' => $region['currency'],
        ]);
        $rate = $percent === null ? null : (int) round($percent * 10_000);
        $active = DB::table('tax_rates')->where($key)->whereNull('effective_to')->lockForUpdate()->first();
        if ($active?->rate_ppm === $rate) {
            return;
        }

        $now = now()->format('Y-m-d H:i:s.u');
        if ($active) {
            if ($now <= $active->effective_from) {
                throw new UnexpectedValueException("Дата окончания ставки для {$region['code']} должна быть позже даты начала.");
            }
            DB::table('tax_rates')->where('id', $active->id)->update(['effective_to' => $now]);
        }
        if ($rate !== null) {
            DB::table('tax_rates')->insert($key + ['rate_ppm' => $rate, 'source_id' => $sourceId, 'effective_from' => $now]);
        }
    }
}
