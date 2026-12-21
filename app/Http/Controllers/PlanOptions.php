<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Services\PlanSlug;
use App\Models\Product;
use App\Models\ProductPlan;

final class PlanOptions
{
    /**
     * @return array{
     *     periods:array<string,list<array{plan:ProductPlan,annual:?ProductPlan,savings:?string}>>,
     *     hasPairs:bool
     * }
     */
    public static function forProduct(Product $product): array
    {
        $plans = $product->plans->sortBy(static fn (ProductPlan $plan): int => $plan->price_cents ?? PHP_INT_MAX);
        $annual = $plans->where('months', 12)->keyBy('plan_id');
        $periods = ['месяц' => [], 'год' => []];
        $hasPairs = false;

        foreach ($plans as $plan) {
            if ($plan->months === 12) {
                continue;
            }
            $monthly = $plan->months === 1 && PlanSlug::durationSlug(mb_strtolower(trim($plan->period))) === '';
            $period = $monthly ? 'месяц' : $plan->period;
            $year = $monthly ? $annual->pull($plan->plan_id) : null;
            $hasPairs = $hasPairs || $year !== null;
            $periods[$period][] = [
                'plan' => $plan,
                'annual' => $year,
                'savings' => self::savings($plan->price_cents, $year?->price_cents),
            ];
        }
        foreach ($annual as $year) {
            $periods['год'][] = ['plan' => $year, 'annual' => null, 'savings' => null];
        }

        return ['periods' => array_filter($periods), 'hasPairs' => $hasPairs];
    }

    private static function savings(?int $monthly, ?int $annual): ?string
    {
        if ($monthly === null || $annual === null || $monthly <= 0 || $annual <= 0 || $annual >= $monthly * 12) {
            return null;
        }

        $difference = $monthly * 12 - $annual;
        $percent = $difference * 100 / ($monthly * 12);
        $label = $percent < 0.1 ? 'менее 0,1' : str_replace('.', ',', (string) round($percent, 1));

        return 'Скидка '.$label.'% · $'.number_format($difference / 100, $difference % 100 ? 2 : 0, ',', ' ');
    }
}
