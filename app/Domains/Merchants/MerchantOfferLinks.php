<?php

declare(strict_types=1);

namespace App\Domains\Merchants;

use App\Models\Product;
use App\Models\ProductPlan;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-import-type Row from StoredOffer as StoredRow
 *
 * @phpstan-type LinkedOffer array{
 *     slug:string,title:string,service:string,category:string,plan:?string,access:string,format:string,kycIncluded:bool,priceKop:?int,
 *     quote:array{sbp:int,...}|null,months?:?int,productId:?int,planId:?int,path:string,
 *     links:list<array{matchKind:string,productId:int,planId:?int,annualId:?int,planPath:?string,annualPath:?string,...}>,...<string,mixed>
 * }
 */
final class MerchantOfferLinks
{
    public static function forShop(string $shop): Builder
    {
        return self::forShops([$shop]);
    }

    /** @param list<string> $shops */
    public static function forShops(array $shops): Builder
    {
        return DB::table('merchant_offer_links as links')
            ->join('merchant_offers as offers', 'offers.id', '=', 'links.offer_id')
            ->join('merchants', 'merchants.id', '=', 'offers.merchant_id')
            ->whereIn('merchants.slug', $shops)
            ->where('offers.is_published', true)
            ->select('links.*', 'offers.offer_key', 'merchants.slug as shop');
    }

    public function relink(?int $merchantId = null): void
    {
        $offers = DB::table('merchant_offers')->when($merchantId, static fn ($query) => $query->where('merchant_id', $merchantId));
        /** @var Collection<int,StoredRow> $items */
        $items = (clone $offers)->where('is_published', true)->get();
        if ($items->isEmpty()) {
            return;
        }

        /** @var Collection<string,int> $products */
        $products = Product::pluck('id', 'slug');
        /** @var Collection<int,Collection<string,int>> $plans */
        $plans = DB::table('product_plans')->get()->groupBy('product_id')->map->pluck('id', 'slug');
        /** @var array<string,string> $kimiAliases */
        $kimiAliases = DB::table('plan_aliases as a')->join('product_plans as p', 'p.id', '=', 'a.plan_id')
            ->where('a.product_id', $products->get('kimi'))->where('a.kind', 'legacy')->pluck('a.alias', 'p.slug')->all();
        $rows = [];
        foreach ($items as $row) {
            $item = StoredOffer::identity($row);
            foreach (OfferTargets::resolve($item, $kimiAliases) as $service => $name) {
                $productId = $products->get($service);
                if ($productId === null) {
                    continue;
                }
                $planId = $name === null ? null : $plans->get($productId)?->get(ProductPlan::catalogSlug($name, 'месяц'));
                $rows[] = [
                    'offer_id' => $row->id, 'product_id' => $productId, 'plan_id' => $planId,
                    'match_kind' => match (true) {
                        $planId === null => 'service',
                        $item['plan'] !== null && $item['service'] === $service && in_array($item['access'], [OfferType::Own->value, OfferType::Unknown->value], true) => 'direct',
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
}
