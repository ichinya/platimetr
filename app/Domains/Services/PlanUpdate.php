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
        $manual = $data->manual;
        if ($manual !== null && $this->skipManualUpdate($plan, $manual->hash)) {
            return;
        }
        if ($plan !== null && ($plan->source_id !== $planSource->id || $plan->period !== $data->price->period)) {
            $this->result->conflicts[] = $plan->name;

            return;
        }

        $plan = $this->preparePlan($plan, $data, $planSource);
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

    private function preparePlan(?ProductPlan $plan, PlanData $data, Source $planSource): ProductPlan
    {
        if ($plan === null) {
            $plan = new ProductPlan([
                'product_id' => $this->product->id,
                'source_id' => $planSource->id,
                'name' => $data->name,
                'period' => $data->price->period,
                'is_published' => true,
            ]);
            $plan->slug = $data->slug;
            $this->result->created++;

            return $plan;
        }
        if ($data->manual === null && $plan->channel !== 'feed') {
            $this->result->attached++;
        }
        $current = $plan->regional_prices ?? [];
        $incoming = $data->price->regionalPrices ?? [];
        ksort($current);
        ksort($incoming);
        if ($plan->price_cents !== $data->price->cents || $current !== $incoming) {
            $this->result->changed++;
        }

        return $plan;
    }

    private function skipManualUpdate(?ProductPlan $plan, string $inputHash): bool
    {
        return $plan !== null && ($plan->input_hash === null || $plan->input_hash === $inputHash);
    }
}
