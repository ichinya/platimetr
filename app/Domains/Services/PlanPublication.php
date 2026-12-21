<?php

declare(strict_types=1);

namespace App\Domains\Services;

use App\Models\Product;
use App\Models\ProductPlan;
use App\Parsers\Contracts\CatalogParser;
use App\Parsers\Support\ManualPricing;
use UnexpectedValueException;

final class PlanPublication
{
    /**
     * @param  array<string, array<string, mixed>>  $records
     * @return array{message: string, error: bool}
     */
    public function apply(CatalogParser $parser, array $records, string $verifiedOn): array
    {
        $product = Product::query()->where('slug', $parser->productSlug())->lockForUpdate()->first();
        if ($product === null) {
            throw new UnexpectedValueException('Сначала добавьте сервис в каталог с кодом '.$parser->productSlug().'.');
        }

        $sources = new PlanSource($parser);
        $plans = $product->plans()->lockForUpdate()->get()->toBase();
        $bySlug = $plans->keyBy('slug');
        $manual = $parser instanceof ManualPricing;
        $linked = $manual ? $bySlug->whereNotNull('input_hash') : $bySlug->where('channel', 'feed');
        $seen = [];
        $result = new PlanSyncResult;
        $update = new PlanUpdate($product, $result);
        foreach ($records as $key => $record) {
            $name = $parser->catalogPlanName($key);
            $price = PlanPrice::fromRecord($record, $name);
            $period = $price->period;
            $details = $manual ? ManualPlanData::fromRecord($record, $name) : null;
            $planSource = $sources->resolve(($record['from_reference'] ?? false) === true);
            $slug = $record['slug'] ?? ProductPlan::catalogSlug($name, $period);
            if (! is_string($slug) || ! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug) || isset($seen[$slug])) {
                throw new UnexpectedValueException("Проверьте слаг тарифа {$name}.");
            }
            $seen[$slug] = true;
            $plan = $bySlug->get($slug);
            $update->save($plan, $slug, $name, $price, $planSource, $details, $verifiedOn);
        }

        /** @var list<string> $absent */
        $absent = $linked->except(array_keys($seen))->pluck('name')->values()->all();

        return $result->summary(count($records), $absent);
    }
}
