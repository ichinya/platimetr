<?php

declare(strict_types=1);

namespace App\Domains\Merchants;

use App\Domains\Services\Kimi;
use App\Models\Product;
use App\Models\ProductPlan;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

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
        $items = (clone $offers)->where('is_published', true)->pluck('details', 'id');
        if ($items->isEmpty()) {
            return;
        }

        $products = Product::pluck('id', 'slug');
        $plans = DB::table('product_plans')->get()->groupBy('product_id')->map->pluck('id', 'slug');
        $rows = [];
        foreach ($items as $id => $details) {
            $item = json_decode($details, true, flags: JSON_THROW_ON_ERROR);
            foreach ($this->targets($item) as $service => $name) {
                $productId = $products->get($service);
                if ($productId === null) {
                    continue;
                }
                $planId = $name === null ? null : $plans->get($productId)?->get(ProductPlan::catalogSlug($name, 'месяц'));
                $rows[] = [
                    'offer_id' => $id, 'product_id' => $productId, 'plan_id' => $planId,
                    'match_kind' => $planId === null ? 'service' : ($item['access'] === OfferType::Own->value ? 'direct' : 'related'),
                ];
            }
        }
        DB::table('merchant_offer_links')->whereIn('offer_id', $offers->select('id'))->delete();
        foreach (array_chunk($rows, 150) as $chunk) {
            DB::table('merchant_offer_links')->insert($chunk);
        }
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, ?string>
     */
    private function targets(array $item): array
    {
        $service = $item['service'];
        $title = $item['title'];
        if ($item['access'] === OfferType::AccountWithSubscription->value) {
            if ($service === 'kimi') {
                return ['kimi' => Kimi::forOffer($title, withDetails: true)];
            }
            if ($service === 'cursor' && preg_match('/^Cursor (Super|Ultra) \+ Grok \1\b/iu', $title, $match)) {
                return ['cursor' => $match[1], 'grok' => $match[1]];
            }
            if ($service === 'claude' && preg_match('/\bMax (5|20)[x×](?:\s|$)/iu', $title, $match)) {
                return ['claude' => $match[1] === '5' ? 'Max' : 'Ultra'];
            }
        }
        if ($item['access'] === OfferType::Unknown->value) {
            if ($service === 'kimi') {
                return ['kimi' => $item['plan'] ?? Kimi::forOffer($item['baseTitle'] ?? $title)];
            }
            if ($service === 'perplexity' && $title === 'Perplexity Pro Trial') {
                return ['perplexity' => 'Pro'];
            }
            if ($service === 'chatgpt' && in_array($title, ['ChatGPT Plus FW', 'ChatGPT Plus 1DW'], true)) {
                return ['chatgpt' => 'Plus'];
            }
        }

        return [$service => $item['plan']];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public function catalogItems(string $shop, array $items, bool $includeUnavailable = false): array
    {
        if (! $includeUnavailable) {
            $items = array_values(array_filter($items, static fn (array $item): bool => $item['quote'] !== null));
        }
        $links = self::forShop($shop)->get();
        $products = Product::whereIn('id', $links->pluck('product_id')->unique())->where('is_published', true)
            ->with(['plans' => fn (HasMany $plans) => $plans->where('is_published', true)
                ->select('id', 'product_id', 'plan_id', 'months', 'name', 'slug', 'period')])
            ->get(['id', 'slug', 'name'])->keyBy('id');
        $byOffer = $links->groupBy('offer_key');
        foreach ($items as $index => $item) {
            if (isset($item['months'])) {
                $items[$index]['baseTitle'] ??= $item['title'];
            }
            $items[$index]['path'] = route('intermediaries.offer', ['shop' => $shop, 'offer' => $item['slug']], false);
            $items[$index]['links'] = [];
            $items[$index]['productId'] = null;
            $items[$index]['planId'] = null;
            foreach ($byOffer->get($item['variant'] ?? $item['slug'], []) as $link) {
                $product = $products->get($link->product_id);
                if ($product === null) {
                    continue;
                }
                $terms = $product->plans->where('plan_id', $link->plan_id);
                $plan = $terms->firstWhere('months', 1);
                $annual = $plan && isset($item['months']) ? $terms->firstWhere('months', 12) : null;
                $path = static fn (?ProductPlan $tariff): string => route('catalog.plan', [
                    'service' => $product->slug, 'tariff' => $tariff?->slug,
                ], false);
                $items[$index]['links'][] = [
                    'productId' => $product->id, 'product' => $product->name, 'service' => $product->slug,
                    'productPath' => $path(null), 'planId' => $plan?->id, 'plan' => $plan?->name,
                    'legacyName' => $plan?->legacyName($product->slug),
                    'planPath' => $plan ? $path($plan) : null,
                    'annualId' => $annual?->id, 'annualPath' => $annual ? $path($annual) : null,
                ];
                if ($item['service'] === $product->slug) {
                    $items[$index]['productId'] = $product->id;
                    $items[$index]['planId'] = $plan?->id;
                }
            }
        }

        return $items;
    }
}
