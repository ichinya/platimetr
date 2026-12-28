<?php

declare(strict_types=1);

namespace App\Domains\Merchants;

use App\Models\Product;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * @phpstan-import-type LinkedOffer from MerchantOfferLinks
 * @phpstan-import-type Catalog from MerchantCatalog
 */
final class ProductOffers
{
    /**
     * @param  array<string,Catalog>  $catalogs
     * @return Collection<string, Collection<int, array<string, mixed>>>
     */
    public static function services(Product $product, array $catalogs): Collection
    {
        $groups = [];
        foreach ($catalogs as $catalog) {
            $name = $catalog['name'];
            foreach ($catalog['items'] as $item) {
                if ($item['productId'] !== $product->id) {
                    continue;
                }
                $kind = MerchantService::forOffer($item);
                if ($kind === null) {
                    continue;
                }
                if ($kind === MerchantService::Kyc) {
                    $item['label'] = Str::of($item['title'])->replaceStart($item['category'].' Верификация личности ', 'KYC · ')->toString();
                }
                $groups[$kind->value][] = $item + ['merchant' => $name, 'checked' => $catalog['date']];
            }
        }

        /** @var Collection<string,Collection<int,array<string,mixed>>> $services */
        $services = collect();
        foreach (MerchantService::cases() as $kind) {
            if (! isset($groups[$kind->value])) {
                continue;
            }

            $services->put($kind->value, collect($groups[$kind->value])
                ->sortBy('quote.sbp')->values());
        }

        return $services;
    }

    /**
     * @param  array<string,Catalog>  $catalogs
     * @return array{merchants: array<string, array{items:list<LinkedOffer>,renewals:array<int,list<LinkedOffer>>,...}>, related: array<int, list<array<string, mixed>>>}
     */
    public static function group(?Product $product, array $catalogs): array
    {
        $result = ['merchants' => [], 'related' => []];
        if ($product === null) {
            return $result;
        }
        foreach ($catalogs as $shop => $data) {
            $offers = [];
            $renewals = [];
            foreach ($data['items'] as $item) {
                $link = collect($item['links'])->firstWhere('productId', '===', $product->id);
                if (! isset($link['planId']) || $item['quote'] === null) {
                    continue;
                }

                if ($link['matchKind'] !== 'direct') {
                    $result['related'][$link['planId']][] = [
                        'merchant' => $data['name'],
                        'title' => $item['title'], 'format' => $item['format'], 'path' => $item['path'],
                        'sbp' => $item['quote']['sbp'], 'estimated' => isset($data['fees']['sbp']),
                    ];

                    continue;
                }

                $months = $item['months'] ?? null;
                if ($months !== null) {
                    $renewals[$link['planId']][] = $item;
                    if ($link['annualId'] !== null) {
                        $renewals[$link['annualId']][] = $item;
                    }
                }
                if (in_array($months, [null, 1], true)) {
                    $offers[] = $item;
                }
            }
            if ($offers !== [] || $renewals !== []) {
                $result['merchants'][$shop] = ['items' => $offers, 'renewals' => $renewals]
                    + Arr::only($data, ['name', 'source', 'date', 'fees']);
            }
        }

        foreach (array_keys($result['related']) as $planId) {
            usort($result['related'][$planId], static fn (array $a, array $b): int => $a['sbp'] <=> $b['sbp']);
        }

        return $result;
    }
}
