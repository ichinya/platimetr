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
    /** @var Collection<array-key,Product> */
    private readonly Collection $products;

    /** @var Collection<string,Collection<int,object{product_id:int,plan_id:?int,match_kind:string}>> */
    private readonly Collection $byOffer;

    /**
     * @param  list<string>  $shops
     * @param  Collection<int,Product>|null  $products
     */
    public function __construct(array $shops, ?Collection $products = null)
    {
        /** @var Collection<int,object{shop:string,offer_key:string,product_id:int,plan_id:?int,match_kind:string}> $links */
        $links = MerchantOfferLinks::forShops($shops)->get();
        $products ??= Product::query()->whereIn('id', $links->pluck('product_id')->unique())->where('is_published', true)
            ->with(['plans' => self::linkedPlans(...)])
            ->get(['id', 'slug', 'name']);
        $this->products = $products->keyBy('id');
        /** @var Collection<string,Collection<int,object{product_id:int,plan_id:?int,match_kind:string}>> $byOffer */
        $byOffer = $links->groupBy(static fn ($link): string => $link->shop.':'.$link->offer_key);
        $this->byOffer = $byOffer;
    }

    public static function linkedPlans(Relation $plans): void
    {
        ProductPlan::published($plans)->without('currentPrices');
    }

    /**
     * @param  list<Offer>  $items
     * @return list<LinkedOffer>
     */
    public function attach(string $shop, array $items): array
    {
        foreach ($items as $index => $item) {
            if (isset($item['months'])) {
                $items[$index]['baseTitle'] ??= $item['title'];
            }
            $items[$index]['path'] = route('intermediaries.offer', ['shop' => $shop, 'offer' => $item['slug']], false);
            $items[$index]['links'] = [];
            $items[$index]['productId'] = null;
            $items[$index]['planId'] = null;
            foreach ($this->byOffer->get($shop.':'.($item['variant'] ?? $item['slug']), []) as $link) {
                $product = $this->products->get($link->product_id);
                if ($product === null) {
                    continue;
                }
                $terms = $product->plans->where('plan_id', $link->plan_id);
                $plan = $terms->first(static fn (ProductPlan $term): bool => $term->billingMonths() === 1);
                $annual = $plan && isset($item['months']) ? $terms->firstWhere('months', 12) : null;
                $path = static fn (?ProductPlan $tariff): string => route('catalog.plan', [
                    'service' => $product->slug, 'tariff' => $tariff?->slug,
                ], false);
                $items[$index]['links'][] = [
                    'productId' => $product->id, 'product' => $product->name, 'service' => $product->slug,
                    'productPath' => $path(null), 'planId' => $plan?->id, 'plan' => $plan?->name,
                    'legacyName' => $plan?->legacy_name, 'matchKind' => $link->match_kind,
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
