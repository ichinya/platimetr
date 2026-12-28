<?php

declare(strict_types=1);

namespace App\Domains\Merchants;

use App\Domains\Merchants\Data\OfferData;
use App\Models\Product;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-import-type Row from StoredOffer
 * @phpstan-import-type LinkedOffer from MerchantOfferLinks
 *
 * @phpstan-type Catalog array{name:string,storeName:string,storeUrl:string,date:?string,source:string,items:list<LinkedOffer>,fees?:array<string,int|float>,receipt?:array<string,string|int>
 * }
 */
final class MerchantCatalog
{
    public function __construct(private readonly MerchantRegistry $registry) {}

    /**
     * @param  Collection<int,Product>|null  $products
     * @return array<string,Catalog>
     */
    public function all(OfferVisibility $visibility = OfferVisibility::Available, ?Collection $products = null): array
    {
        return $this->catalogs($this->registry->all(), $visibility, $products);
    }

    /** @return Catalog|null */
    public function get(MerchantContract $provider, OfferVisibility $visibility = OfferVisibility::Available): ?array
    {
        $slug = $provider::slug();

        return $this->catalogs([$slug => $provider], $visibility)[$slug] ?? null;
    }

    /**
     * @param  array<string,MerchantContract>  $providers
     * @param  Collection<int,Product>|null  $products
     * @return array<string,Catalog>
     */
    private function catalogs(array $providers, OfferVisibility $visibility, ?Collection $products = null): array
    {
        $shops = array_keys($providers);
        /** @var Collection<string,object{id:int,snapshot_date:?string,url:string,is_published:int}> $merchants */
        $merchants = DB::table('merchants')->whereIn('slug', $shops)->get()->keyBy('slug');
        /** @var list<int> $ids */
        $ids = $merchants->where('is_published', true)->pluck('id')->all();
        $offers = $visibility === OfferVisibility::AllPublished ? DB::table('merchant_offers')->where('is_published', true) : self::availableOffers();
        /** @var Collection<int,Row> $rows */
        $rows = $offers->whereIn('merchant_id', $ids)->orderBy('sort_order')->get();
        $prices = StoredOffer::prices($rows);
        $methods = MerchantPricing::current($ids);
        $links = new CatalogLinks($shops, $products);
        $byMerchant = $rows->groupBy('merchant_id');
        $catalogs = [];
        foreach ($providers as $slug => $provider) {
            $merchant = $merchants->get($slug);
            if ($merchant !== null && ! $merchant->is_published) {
                continue;
            }

            $data = $merchant === null ? $provider->snapshot() : [
                'date' => $merchant->snapshot_date, 'source' => $merchant->url, 'items' => [],
            ];
            $rules = $merchant === null ? $provider->paymentMethods() : ($methods[$merchant->id] ?? []);
            $items = array_map(static fn (OfferData $offer): array => $offer->toArray(), $data['items']);
            foreach ($byMerchant->get($merchant->id ?? 0, []) as $row) {
                $items[] = StoredOffer::hydrate($row, $prices[$row->id] ?? [], $rules);
            }

            if ($visibility === OfferVisibility::Available) {
                $items = array_values(array_filter($items, static fn (array $item): bool => $item['quote'] !== null));
            }
            if ($rules !== []) {
                $data['fees'] = MerchantPricing::estimates($rules);
            }
            $data['items'] = $links->attach($slug, $items);
            $data['name'] = $provider->name();
            $data['storeName'] = $provider->genitiveName();
            $data['storeUrl'] = route('intermediaries.store', $slug, false);
            $catalogs[$slug] = $data + $provider->metadata();
        }

        return $catalogs;
    }

    public static function availableOffers(): Builder
    {
        return DB::table('merchant_offers')
            ->where('is_published', true)
            ->where('available', true)
            ->whereIn('merchant_id', DB::table('merchants')->select('id')->where('is_published', true))
            ->whereExists(DB::table('merchant_offer_prices')
                ->whereColumn('offer_id', 'merchant_offers.id')->where('currency', 'RUB')->whereNull('closed_at'));
    }
}
