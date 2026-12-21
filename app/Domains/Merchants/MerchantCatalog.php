<?php

declare(strict_types=1);

namespace App\Domains\Merchants;

use App\Models\Product;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class MerchantCatalog
{
    public function __construct(
        private readonly MerchantRegistry $registry,
        private readonly MerchantOfferLinks $links,
    ) {}

    /** @return array<string, array<string,mixed>> */
    public function all(bool $includeUnavailable = false): array
    {
        $catalogs = [];
        foreach ($this->registry->all() as $slug => $provider) {
            $catalogs[$slug] = $this->get($provider, $includeUnavailable);
        }

        return $catalogs;
    }

    /** @return array{name:string,storeName:string,storeUrl:string,date:?string,source:string,items:list<array<string,mixed>>,fees?:array<string,int>} */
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

    /** @return array{date:string,source:string,items:list<array<string,mixed>>}|null */
    private function stored(string $shop, bool $includeUnavailable): ?array
    {
        $merchant = DB::table('merchants')->where('slug', $shop)->first();
        if (! $merchant) {
            return null;
        }
        $offers = $includeUnavailable ? DB::table('merchant_offers')->where('is_published', true) : self::availableOffers();
        $items = $offers->where('merchant_id', $merchant->id)->orderBy('sort_order')
            ->pluck('details')->map(static fn (string $json): array => json_decode($json, true, flags: JSON_THROW_ON_ERROR));

        return ['date' => $merchant->snapshot_date, 'items' => $items->all(), 'source' => $merchant->url];
    }

    /** @return array{merchants: array<string, array<string, mixed>>, related: array<int, list<array<string, mixed>>>} */
    public function forProduct(?Product $product): array
    {
        $result = ['merchants' => [], 'related' => []];
        if ($product === null) {
            return $result;
        }

        foreach ($this->all() as $shop => $data) {
            $offers = [];
            $renewals = [];
            foreach ($data['items'] as $item) {
                $link = collect($item['links'])->firstWhere('productId', '===', $product->id);
                if (! isset($link['planId'])) {
                    continue;
                }

                $direct = $item['plan'] !== null && $item['productId'] === $product->id;
                if ($direct && isset($item['months'])) {
                    $renewals[$link['planId']][] = $item;
                    if ($link['annualId'] !== null) {
                        $renewals[$link['annualId']][] = $item;
                    }
                }
                if ($direct && ($item['months'] ?? 1) === 1) {
                    $offers[] = $item;
                } elseif (! $direct || ! isset($item['months'])) {
                    $result['related'][$link['planId']][] = [
                        'merchant' => $data['name'],
                        'title' => $item['title'], 'format' => $item['format'], 'path' => $item['path'],
                        'sbp' => $item['quote']['sbp'], 'estimated' => isset($data['fees']['sbp']),
                    ];
                }
            }
            if ($offers || $renewals) {
                $result['merchants'][$shop] = ['items' => $offers, 'renewals' => $renewals]
                    + Arr::only($data, ['name', 'source', 'date', 'fees']);
            }
        }

        foreach (array_keys($result['related']) as $planId) {
            usort($result['related'][$planId], static fn (array $a, array $b): int => $a['sbp'] <=> $b['sbp']);
        }

        return $result;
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
                    $item['label'] = str($item['title'])->replaceStart($item['category'].' Верификация личности ', 'KYC · ')->toString();
                }
                if ($kind !== null) {
                    $groups[$kind->value][] = $item + ['merchant' => $name, 'checked' => $catalog['date']];
                }
            }
        }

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
