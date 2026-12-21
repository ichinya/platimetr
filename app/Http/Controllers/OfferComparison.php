<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Merchants\MerchantService;
use App\Models\Product;
use Illuminate\Support\Collection;

/** @phpstan-import-type LinkedOffer from \App\Domains\Merchants\MerchantOfferLinks */
final class OfferComparison
{
    /**
     * @param  LinkedOffer  $item
     * @param  Collection<non-negative-int,LinkedOffer>  $items
     * @return array<string,mixed>
     */
    public static function forOffer(array $item, Collection $items): array
    {
        $variants = $items->where('service', 'chatgpt')->whereInStrict('plan', ['Pro 100', 'Pro 200', 'Pro 500'])
            ->sortBy('plan');
        $product = $item['productId'] === null ? null : Product::query()->where('is_published', true)->find($item['productId']);
        $link = $item['plan'] === null ? null : collect($item['links'])->firstWhere('productId', '===', $item['productId']);
        $terms = collect();
        if (isset($item['months'], $item['quote'])) {
            $terms = $items->whereStrict('service', $item['service'])->whereNotNull('months')
                ->whereStrict($item['planId'] === null ? 'plan' : 'planId', $item['planId'] ?? $item['plan'])
                ->sortBy('months')->values();
        }
        $comparison = isset($link['planPath']) ? url($link['planPath']) : null;
        $annual = isset($link['annualPath']) ? url($link['annualPath']) : null;

        return [
            'terms' => $terms,
            'annual' => $annual,
            'monthly' => $comparison,
            'variants' => $variants->contains('slug', $item['slug']) ? $variants : [],
            'product' => $product,
            'serviceKind' => $product && $item['quote'] ? MerchantService::forOffer($item) : null,
            'comparison' => ($item['months'] ?? null) === 12 && $annual ? $annual : $comparison,
        ];
    }
}
