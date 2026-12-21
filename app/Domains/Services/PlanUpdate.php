<?php

declare(strict_types=1);

namespace App\Domains\Services;

use App\Models\Product;
use App\Models\ProductPlan;
use App\Models\Source;
use Illuminate\Support\Facades\DB;

final class PlanUpdate
{
    public function __construct(private readonly Product $product, private readonly PlanSyncResult $result) {}

    public function save(?ProductPlan $plan, string $slug, string $name, PlanPrice $price, Source $planSource, ?ManualPlanData $manual, string $verifiedOn): void
    {
        $product = $this->product;
        $result = $this->result;
        $period = $price->period;
        $cents = $price->cents;
        $regionalPrices = $price->regionalPrices;
        if ($manual?->skip($plan)) {
            return;
        }
        if ($plan === null) {
            $plan = new ProductPlan([
                'product_id' => $product->id,
                'source_id' => $planSource->id,
                'name' => $name,
                'period' => $period,
                'is_published' => true,
            ]);
            $plan->slug = $slug;
            $result->created++;
        } elseif ($plan->source_id !== $planSource->id || $plan->period !== $period) {
            $result->conflicts[] = $plan->name;

            return;
        } else {
            if (! $manual && $plan->channel !== 'feed') {
                $result->attached++;
            }
            if ($plan->price_cents !== $cents || $plan->regional_prices !== $regionalPrices) {
                $result->changed++;
            }
        }

        $plan->channel = $manual ? 'manual' : 'feed';
        $plan->input_hash = $manual?->hash;
        if ($manual) {
            $plan->name = $name;
            $plan->note = $manual->note;
        }
        $plan->price_cents = $cents;
        $plan->regional_prices = $regionalPrices;
        $plan->verified_on = $manual?->verifiedOn ?? $verifiedOn;
        $plan->save();
        if ($product->slug === 'kimi' && ($alias = Kimi::LEGACY_NAMES[$name] ?? null)) {
            DB::table('plan_aliases')->updateOrInsert(
                ['product_id' => $product->id, 'alias_key' => mb_strtolower($alias)],
                ['plan_id' => $plan->plan_id, 'alias' => $alias, 'kind' => 'legacy']
            );
        }
    }
}
