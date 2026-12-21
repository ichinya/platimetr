<?php

declare(strict_types=1);

namespace App\Domains\Services;

use App\Domains\Services\Data\PlanData;
use App\Models\Product;
use App\Models\ProductPlan;
use App\Models\Source;
use Illuminate\Support\Facades\DB;

final class PlanUpdate
{
    public function __construct(private readonly Product $product, private readonly PlanSyncResult $result) {}

    public function save(?ProductPlan $plan, PlanData $data, Source $planSource, string $verifiedOn): void
    {
        $product = $this->product;
        $result = $this->result;
        $manual = $data->manual;
        if ($manual !== null && $this->skipManualUpdate($plan, $manual->hash)) {
            return;
        }
        if ($plan === null) {
            $plan = new ProductPlan([
                'product_id' => $product->id,
                'source_id' => $planSource->id,
                'name' => $data->name,
                'period' => $data->price->period,
                'is_published' => true,
            ]);
            $plan->slug = $data->slug;
            $result->created++;
        }
        if ($plan->exists) {
            if ($plan->source_id !== $planSource->id || $plan->period !== $data->price->period) {
                $result->conflicts[] = $plan->name;

                return;
            }
            if (! $manual && $plan->channel !== 'feed') {
                $result->attached++;
            }
            if ($plan->price_cents !== $data->price->cents || $plan->regional_prices !== $data->price->regionalPrices) {
                $result->changed++;
            }
        }

        $plan->channel = $manual ? 'manual' : 'feed';
        $plan->input_hash = $manual?->hash;
        if ($manual) {
            $plan->name = $data->name;
            $plan->note = $manual->note;
        }
        $plan->price_cents = $data->price->cents;
        $plan->regional_prices = $data->price->regionalPrices;
        $plan->verified_on = $manual->verifiedOn ?? $verifiedOn;
        $plan->save();
        if ($product->slug === 'kimi' && ($alias = Kimi::LEGACY_NAMES[$data->name] ?? null)) {
            DB::table('plan_aliases')->updateOrInsert(
                ['product_id' => $product->id, 'alias_key' => mb_strtolower($alias)],
                ['plan_id' => $plan->plan_id, 'alias' => $alias, 'kind' => 'legacy']
            );
        }
    }

    private function skipManualUpdate(?ProductPlan $plan, string $inputHash): bool
    {
        return $plan !== null && ($plan->input_hash === null || $plan->input_hash === $inputHash);
    }
}
