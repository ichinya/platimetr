<?php

declare(strict_types=1);

namespace App\Domains\Merchants;

use App\Models\Product;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * @phpstan-import-type Offer from \App\Domains\Merchants\MerchantContract
 * @phpstan-import-type LinkedOffer from MerchantOfferLinks
 *
 * @phpstan-type Catalog array{
 *     name:string,storeName:string,storeUrl:string,date:?string,source:string,items:list<LinkedOffer>,
 *     fees?:array<string,int>,receipt?:array<string,string|int>
 * }
 */
final class MerchantCatalog
{
    public function __construct(
        private readonly MerchantRegistry $registry,
        private readonly MerchantOfferLinks $links,
    ) {}

    /** @return array<string,Catalog> */
    public function all(bool $includeUnavailable = false): array
    {
        $catalogs = [];
        foreach ($this->registry->all() as $slug => $provider) {
            $catalogs[$slug] = $this->get($provider, $includeUnavailable);
        }

        return $catalogs;
    }

    /** @return Catalog */
    public function get(MerchantContract $provider, bool $includeUnavailable = false): array
    {
        $slug = $provider::slug();
        $data = $this->stored($slug, $includeUnavailable) ?? $provider->snapshot();
        $data['items'] = $this->links->catalogItems($slug, $data['items'], $includeUnavailable);
        $data['name'] = $provider->name();
        $data['storeName'] = $provider->name(genitive: true);
        $data['storeUrl'] = route('intermediaries.store', $slug, false);

        return $data + $provider->metadata();
    }

    public static function availableOffers(): Builder
    {
        return DB::table('merchant_offers')
            ->where('is_published', true)
            ->where('available', true)
            ->whereIn('merchant_id', DB::table('merchants')->select('id')->where('is_published', true))
            ->whereExists(DB::table('merchant_offer_prices')
                ->whereColumn('offer_id', 'merchant_offers.id')->whereNull('closed_at'));
    }

    /** @return array{date:?string,source:string,items:list<Offer>}|null */
    private function stored(string $shop, bool $includeUnavailable): ?array
    {
        /** @var object{id:int,snapshot_date:?string,url:string}|null $merchant */
        $merchant = DB::table('merchants')->where('slug', $shop)->first();
        if (! $merchant) {
            return null;
        }
        $offers = $includeUnavailable ? DB::table('merchant_offers')->where('is_published', true) : self::availableOffers();
        $items = $offers->where('merchant_id', $merchant->id)->orderBy('sort_order')
            ->pluck('details')->map(static function (string $json): array {
                /** @var Offer */
                return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
            });

        return ['date' => $merchant->snapshot_date, 'items' => array_values($items->all()), 'source' => $merchant->url];
    }

    /** @return array{merchants: array<string, array{items:list<LinkedOffer>,renewals:array<int,list<LinkedOffer>>,...}>, related: array<int, list<array<string, mixed>>>} */
    public function forProduct(?Product $product): array
    {
        return $product === null ? ['merchants' => [], 'related' => []] : ProductOffers::group($product, $this->all());
    }

    /** @return Collection<string, Collection<int, array<string, mixed>>> */
    public function serviceOffers(Product $product): Collection
    {
        $groups = [];
        foreach ($this->all() as $catalog) {
            $name = $catalog['name'];
            foreach ($catalog['items'] as $item) {
                if ($item['productId'] !== $product->id) {
                    continue;
                }
                $kind = MerchantService::forOffer($item);
                if ($kind === MerchantService::Kyc) {
                    $item['label'] = Str::of($item['title'])->replaceStart($item['category'].' Верификация личности ', 'KYC · ')->toString();
                }
                if ($kind !== null) {
                    $groups[$kind->value][] = $item + ['merchant' => $name, 'checked' => $catalog['date']];
                }
            }
        }

        /** @var Collection<string,Collection<int,array<string,mixed>>> $services */
        $services = collect();
        foreach (MerchantService::cases() as $kind) {
            if (isset($groups[$kind->value])) {
                $services->put($kind->value, collect($groups[$kind->value])
                    ->sortBy('quote.sbp')->values());
            }
        }

        return $services;
    }
}
