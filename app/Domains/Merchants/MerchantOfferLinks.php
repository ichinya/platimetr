<?php

declare(strict_types=1);

namespace App\Domains\Merchants;

use App\Models\Product;
use App\Models\ProductPlan;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-import-type Offer from \App\Domains\Merchants\MerchantContract
 *
 * @phpstan-type LinkedOffer array{
 *     slug:string,title:string,service:string,category:string,plan:?string,access:string,format:string,kycIncluded:bool,priceKop:?int,
 *     quote:array{sbp:int,...}|null,months?:?int,productId:?int,planId:?int,path:string,
 *     links:list<array{productId:int,planId:?int,annualId:?int,planPath:?string,annualPath:?string,...}>,...<string,mixed>
 * }
 */
final class MerchantOfferLinks
{
    public static function forShop(string $shop): Builder
    {
        return DB::table('merchant_offer_links as links')
            ->join('merchant_offers as offers', 'offers.id', '=', 'links.offer_id')
            ->join('merchants', 'merchants.id', '=', 'offers.merchant_id')
            ->where('merchants.slug', $shop)
            ->select('links.*', 'offers.offer_key');
    }

    public function relink(?int $merchantId = null): void
    {
        $offers = DB::table('merchant_offers')->when($merchantId, fn ($query) => $query->where('merchant_id', $merchantId));
        /** @var Collection<int,string> $items */
        $items = (clone $offers)->where('is_published', true)->pluck('details', 'id');
        if ($items->isEmpty()) {
            return;
        }

        /** @var Collection<string,int> $products */
        $products = Product::pluck('id', 'slug');
        /** @var Collection<int,Collection<string,int>> $plans */
        $plans = DB::table('product_plans')->get()->groupBy('product_id')->map->pluck('id', 'slug');
        $rows = [];
        foreach ($items as $id => $details) {
            /** @var Offer $item */
            $item = json_decode($details, true, flags: JSON_THROW_ON_ERROR);
            foreach (OfferTargets::resolve($item) as $service => $name) {
                $productId = $products->get($service);
                if ($productId === null) {
                    continue;
                }
                $planId = $name === null ? null : $plans->get($productId)?->get(ProductPlan::catalogSlug($name, 'месяц'));
                $rows[] = [
                    'offer_id' => $id, 'product_id' => $productId, 'plan_id' => $planId,
                    'match_kind' => match (true) {
                        $planId === null => 'service',
                        $item['access'] === OfferType::Own->value => 'direct',
                        default => 'related',
                    },
                ];
            }
        }
        DB::table('merchant_offer_links')->whereIn('offer_id', $offers->select('id'))->delete();
        foreach (array_chunk($rows, 150) as $chunk) {
            DB::table('merchant_offer_links')->insert($chunk);
        }
    }

    /**
     * @param  list<Offer>  $items
     * @return list<LinkedOffer>
     */
    public function catalogItems(string $shop, array $items, bool $includeUnavailable = false): array
    {
        return CatalogLinks::attach($shop, $items, $includeUnavailable);
    }
}
