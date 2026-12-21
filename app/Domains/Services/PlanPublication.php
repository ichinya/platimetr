<?php

declare(strict_types=1);

namespace App\Domains\Services;

use App\Domains\Services\Data\PlanData;
use App\Models\Product;
use App\Parsers\Contracts\CatalogParser;
use App\Parsers\Support\ManualPricing;
use UnexpectedValueException;

final class PlanPublication
{
    /**
     * @param  list<PlanData>  $records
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
        $linked = $parser instanceof ManualPricing ? $bySlug->whereNotNull('input_hash') : $bySlug->where('channel', 'feed');
        $seen = [];
        $result = new PlanSyncResult;
        $update = new PlanUpdate($product, $result);
        foreach ($records as $data) {
            if (isset($seen[$data->slug])) {
                throw new UnexpectedValueException("Проверьте слаг тарифа {$data->name}.");
            }
            $seen[$data->slug] = true;
            $update->save($bySlug->get($data->slug), $data, $sources->resolve($data), $verifiedOn);
        }

        /** @var list<string> $absent */
        $absent = $linked->except(array_keys($seen))->pluck('name')->values()->all();

        return $result->summary(count($records), $absent);
    }
}
