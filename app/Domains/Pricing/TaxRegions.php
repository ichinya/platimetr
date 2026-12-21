<?php

declare(strict_types=1);

namespace App\Domains\Pricing;

use App\Models\Source;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use UnexpectedValueException;

final class TaxRegions
{
    private const array METADATA = [
        'GB' => ['aliases' => ['uk'], 'source' => 'https://www.gov.uk/vat-rates'],
        'SG' => ['aliases' => ['singapur'], 'source' => 'https://www.iras.gov.sg/taxes/goods-services-tax-%28gst%29/consumers/purchasing-remote-services-from-overseas-service-providers'],
        'US-OR' => ['aliases' => ['oregon', 'орегон', 'us-oregon'], 'source' => 'https://www.oregon.gov/dor/programs/businesses/pages/sales-tax.aspx'],
    ];

    /** @return list<array{code:string,slug:string,name:string,currency:string,rate:int|float,aliases?:list<string>,source?:string}> */
    public static function all(): array
    {
        $now = now()->format('Y-m-d H:i:s.u');
        /** @var Collection<int,object{country:string,subdivision:string,slug:string,name:string,currency:string,rate_ppm:int}> $rows */
        $rows = DB::table('tax_regions as r')
            ->join('tax_rates as t', static function (JoinClause $join): void {
                $join->on('r.country', '=', 't.country')->on('r.subdivision', '=', 't.subdivision');
            })
            ->where('t.effective_from', '<=', $now)
            ->where(static function (Builder $query) use ($now): void {
                $query->whereNull('t.effective_to')->orWhere('t.effective_to', '>', $now);
            })
            ->orderBy('r.name')->orderByDesc('t.effective_from')
            ->get(['r.country', 'r.subdivision', 'r.slug', 'r.name', 'r.currency', 't.rate_ppm']);

        $regions = [];
        foreach ($rows as $row) {
            $code = $row->country.($row->subdivision === '' ? '' : '-'.$row->subdivision);
            $regions[$code] ??= [
                'code' => $code, 'slug' => $row->slug, 'name' => $row->name,
                'currency' => $row->currency, 'rate' => $row->rate_ppm / 10_000,
            ] + (self::METADATA[$code] ?? []);
        }

        return array_values($regions);
    }

    public function sync(): void
    {
        /** @var list<array{code:string,slug:string,name:string,currency:string,rate?:int|float|null}> $regions */
        $regions = File::json(resource_path('js/pricing/tax-regions.json'), JSON_THROW_ON_ERROR);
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
