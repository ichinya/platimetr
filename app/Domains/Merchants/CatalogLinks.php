<?php

declare(strict_types=1);

namespace App\Domains\Merchants;

use App\Models\Product;
use App\Models\ProductPlan;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;

/**
 * @phpstan-import-type Offer from MerchantContract
 * @phpstan-import-type LinkedOffer from MerchantOfferLinks
 */
final class CatalogLinks
{
    /**
     * @param  list<Offer>  $items
     * @return list<LinkedOffer>
     */
    public static function attach(string $shop, array $items, bool $includeUnavailable = false): array
    {
        if (! $includeUnavailable) {
            $items = array_values(array_filter($items, static fn (array $item): bool => $item['quote'] !== null));
        }
        $links = MerchantOfferLinks::forShop($shop)->get();
        $products = Product::query()->whereIn('id', $links->pluck('product_id')->unique())->where('is_published', true)
            ->with(['plans' => fn (Relation $plans) => $plans->where('is_published', true)
                ->select('id', 'product_id', 'plan_id', 'months', 'name', 'slug', 'period')])
            ->get(['id', 'slug', 'name'])->keyBy('id');
        /** @var Collection<string,Collection<int,object{product_id:int,plan_id:?int}>> $byOffer */
        $byOffer = $links->groupBy('offer_key');
        foreach ($items as $index => $item) {
            if (isset($item['months'])) {
                $items[$index]['baseTitle'] ??= $item['title'];
            }
            $items[$index]['path'] = route('intermediaries.offer', ['shop' => $shop, 'offer' => $item['slug']], false);
            $items[$index]['links'] = [];
            $items[$index]['productId'] = null;
            $items[$index]['planId'] = null;
            foreach ($byOffer->get($item['variant'] ?? $item['slug'], []) as $link) {
                $product = $products->get($link->product_id);
                if ($product === null) {
                    continue;
                }
                $terms = $product->plans->where('plan_id', $link->plan_id);
                $plan = $terms->firstWhere('months', 1);
                $annual = $plan && isset($item['months']) ? $terms->firstWhere('months', 12) : null;
                $path = static fn (?ProductPlan $tariff): string => route('catalog.plan', [
                    'service' => $product->slug, 'tariff' => $tariff?->slug,
                ], false);
                $items[$index]['links'][] = [
                    'productId' => $product->id, 'product' => $product->name, 'service' => $product->slug,
                    'productPath' => $path(null), 'planId' => $plan?->id, 'plan' => $plan?->name,
                    'legacyName' => $plan?->legacyName($product->slug),
                    'planPath' => $plan ? $path($plan) : null,
                    'annualId' => $annual?->id, 'annualPath' => $annual ? $path($annual) : null,
                ];
                if ($item['service'] === $product->slug) {
                    $items[$index]['productId'] = $product->id;
                    $items[$index]['planId'] = $plan?->id;
                }
            }
        }

        /** @var list<LinkedOffer> */
        return $items;
    }
}
