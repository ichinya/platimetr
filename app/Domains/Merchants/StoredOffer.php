<?php

declare(strict_types=1);

namespace App\Domains\Merchants;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-import-type Offer from MerchantContract
 * @phpstan-import-type Methods from MerchantPricing
 *
 * @phpstan-type Identity array{title:string,access:string,service:string,category:string,plan:?string,baseTitle?:string,lastPriceKop?:int,lastCryptoKop?:int,receipt?:bool,checkout?:bool,hasSource?:bool,...<string,mixed>}
 * @phpstan-type Row object{id:int,merchant_id:int,slug:string,title:string,details:string,offer_key:string,access_type:string,is_published:int,includes_kyc:int,stock:?int,available:int,duration_count:?int,duration_unit:?string,url:?string,requirement:?string}
 */
final class StoredOffer
{
    /**
     * @param  Offer  $item
     * @param  array<string,int>  $prices
     * @return array<string,mixed>
     */
    public static function details(array $item, array $prices): array
    {
        $details = array_diff_key($item, array_flip([
            'slug', 'title', 'access', 'format', 'kycIncluded', 'requirement', 'stock', 'available',
            'months', 'days', 'variant', 'source', 'priceKop', 'cryptoKop', 'quote', 'own',
        ]));
        if (isset($item['priceKop']) && ! isset($prices['base']) && $item['priceKop'] !== ($prices['sbp'] ?? null)) {
            $details['lastPriceKop'] = $item['priceKop'];
        }
        if (isset($item['cryptoKop']) && ! isset($prices['crypto'])) {
            $details['lastCryptoKop'] = $item['cryptoKop'];
        }
        if (isset($item['source'])) {
            $details['hasSource'] = true;
        }
        if (isset($item['quote']['receipt'])) {
            $details['receipt'] = $item['quote']['receipt'];
            $details['checkout'] = $item['quote']['checkout'];
        }
        if (($details['baseTitle'] ?? null) === $item['title']) {
            unset($details['baseTitle']);
        }

        return $details;
    }

    /**
     * @param  Row  $row
     * @return Identity
     */
    public static function identity(object $row): array
    {
        /** @var Identity $details */
        $details = json_decode($row->details, true, flags: JSON_THROW_ON_ERROR);

        return ['title' => $row->title, 'access' => $row->access_type] + $details;
    }

    /**
     * @param  Collection<int,Row>  $rows
     * @return array<int,array<string,int>>
     */
    public static function prices(Collection $rows): array
    {
        $prices = [];
        /** @var object{offer_id:int,method:string,amount_minor:int} $price */
        foreach (DB::table('merchant_offer_prices')->whereIn('offer_id', $rows->pluck('id'))
            ->where('currency', 'RUB')->whereNull('closed_at')->get() as $price) {
            $prices[$price->offer_id][$price->method] = $price->amount_minor;
        }

        return $prices;
    }

    /**
     * @param  Row  $row
     * @param  array<string,int>  $prices
     * @param  Methods  $methods
     * @return Offer
     */
    public static function hydrate(object $row, array $prices, array $methods): array
    {
        $item = self::identity($row);
        $price = $prices['base'] ?? $item['lastPriceKop'] ?? $prices['sbp'] ?? null;
        $quote = $row->available && $prices !== [] ? MerchantPricing::quote($price, $methods, $prices) : null;
        if ($quote !== null && isset($item['receipt'])) {
            $quote += [
                'receipt' => $item['receipt'] && isset($prices['sbp']),
                'checkout' => $item['checkout'] && isset($prices['sbp'], $prices['card']),
            ];
        }
        $item = self::attributes($row, $item);
        if ($row->offer_key !== $row->slug) {
            $item['variant'] = $row->offer_key;
            $item['cryptoKop'] = $prices['crypto'] ?? $item['lastCryptoKop'] ?? null;
            if ($quote !== null) {
                $quote += ['crypto' => null];
            }
        }
        unset($item['receipt'], $item['checkout'], $item['hasSource'], $item['lastPriceKop'], $item['lastCryptoKop']);

        /** @var Offer */
        return [
            'slug' => $row->slug, 'priceKop' => $price, 'quote' => $quote,
            'format' => OfferType::from($row->access_type)->label(), 'kycIncluded' => (bool) $row->includes_kyc,
            'months' => $row->duration_unit === 'month' ? $row->duration_count : null,
            'days' => $row->duration_unit === 'day' ? $row->duration_count : null, 'requirement' => $row->requirement,
        ] + $item;
    }

    /**
     * @param  Row  $row
     * @param  Identity  $item
     * @return Identity
     */
    private static function attributes(object $row, array $item): array
    {
        if ($item['hasSource'] ?? false) {
            $item['source'] = $row->url;
        }
        if ($row->stock === null) {
            $item['available'] = (bool) $row->available;

            return $item;
        }
        $item['stock'] = $row->stock;
        $item['own'] = $row->access_type === OfferType::Own->value;
        $item['baseTitle'] ??= $row->title;

        return $item;
    }
}
