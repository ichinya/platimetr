<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Pricing\TaxRegions;
use App\Models\Product;
use App\Models\ProductPlan;
use Illuminate\Http\Request;

final class CatalogSelection
{
    /**
     * @param  list<array{slug:string,code:string,name:string,aliases?:list<string>,...}>|null  $regions
     * @return array{mode: string, value?: string}
     */
    public static function resolveTax(string $segment, ?array $regions = null): array
    {
        $segment = mb_strtolower($segment);
        if (preg_match('/^(?:(?:tax|nalog|налог)[- ]?)?([0-9]{1,3}(?:[.,][0-9]{1,4})?)$/D', $segment, $matches)) {
            $rate = str_replace(',', '.', $matches[1]);
            abort_if($rate > 100, 404);

            return ['mode' => 'custom', 'value' => $rate];
        }

        if (in_array($segment, ['us', 'usa', 'united-states', 'сша'], true)) {
            return ['mode' => 'US'];
        }

        foreach ($regions ?? TaxRegions::all() as $region) {
            $names = [$region['slug'], strtolower($region['code']), mb_strtolower($region['name']), ...($region['aliases'] ?? [])];
            if (in_array($segment, $names, true)) {
                return ['mode' => $region['code']];
            }
        }

        abort(404);
    }

    public static function resolvePlan(Product $product, ?string $tariff, Request $request): ?ProductPlan
    {
        $plans = $product->plans;
        if ($tariff !== null) {
            $plan = $plans->firstWhere('slug', '===', $tariff);
            if ($plan === null && $product->slug === 'chatgpt' && $tariff === 'pro') {
                $plan = $plans->firstWhere('slug', 'pro-200');
            }

            return $plan ?? abort(404);
        }
        if ($request->filled('tariff')) {
            return $plans->firstWhere('name', '===', $request->query('tariff')) ?? abort(404);
        }
        if ($request->filled('plan')) {
            return $plans->first(static fn (ProductPlan $plan): bool => (string) $plan->id === $request->query('plan')) ?? abort(404);
        }
        if ($product->slug === 'claude' && $request->query('example') === '1') {
            return $plans->firstWhere('slug', 'max') ?? abort(404);
        }

        return null;
    }
}
