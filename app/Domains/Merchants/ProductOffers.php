<?php

declare(strict_types=1);

namespace App\Domains\Merchants;

use App\Models\Product;
use Illuminate\Support\Arr;

/**
 * @phpstan-import-type LinkedOffer from MerchantOfferLinks
 * @phpstan-import-type Catalog from MerchantCatalog
 */
final class ProductOffers
{
    /**
     * @param  array<string,Catalog>  $catalogs
     * @return array{merchants: array<string, array{items:list<LinkedOffer>,renewals:array<int,list<LinkedOffer>>,...}>, related: array<int, list<array<string, mixed>>>}
     */
    public static function group(Product $product, array $catalogs): array
    {
        $result = ['merchants' => [], 'related' => []];
        foreach ($catalogs as $shop => $data) {
            $offers = [];
            $renewals = [];
            foreach ($data['items'] as $item) {
                $link = collect($item['links'])->firstWhere('productId', '===', $product->id);
                if (! isset($link['planId']) || $item['quote'] === null) {
                    continue;
                }

                $direct = $item['plan'] !== null && $item['productId'] === $product->id;
                if (! $direct) {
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
