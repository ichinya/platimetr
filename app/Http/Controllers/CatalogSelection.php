<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Pricing\TaxRegions;
use App\Models\Product;
use App\Models\ProductPlan;
use Illuminate\Http\Request;

final class CatalogSelection
{
    /** @return array{mode: string, value?: string} */
    public static function resolveTax(string $segment): array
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

        foreach (TaxRegions::all() as $region) {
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
        } elseif ($request->filled('tariff')) {
            $plan = $plans->firstWhere('name', '===', $request->query('tariff'));
        } elseif ($request->filled('plan')) {
            $plan = $plans->first(fn (ProductPlan $plan): bool => (string) $plan->id === $request->query('plan'));
        } elseif ($product->slug === 'claude' && $request->query('example') === '1') {
            $plan = $plans->firstWhere('slug', 'max');
        } else {
            return null;
        }

        abort_if($plan === null, 404);

        return $plan;
    }
}
