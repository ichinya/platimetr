<?php

declare(strict_types=1);

namespace App\Domains\Merchants;

use App\Domains\Pricing\PriceHistory;
use App\Models\Source;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

final class MerchantSynchronizer
{
    public function __construct(
        private readonly MerchantRegistry $registry,
        private readonly MerchantOfferLinks $links,
        private readonly PriceHistory $history,
    ) {}

    /** @param list<string> $except */
    public function sync(?string $shop = null, array $except = []): void
    {
        foreach ($this->registry->all() as $slug => $provider) {
            if (($shop !== null && $shop !== $slug) || in_array($slug, $except, true)) {
                continue;
            }

            $snapshot = $provider->snapshot() + $provider->metadata();
            if ($snapshot['items'] !== []) {
                DB::transaction(fn () => $this->publish($provider, $snapshot));
            }
        }
    }

    /** @param array{date:string,source:string,items:list<array<string,mixed>>,fees?:array<string,int>} $snapshot */
    private function publish(MerchantContract $merchant, array $snapshot): void
    {
        $shop = $merchant::slug();
        $name = $merchant->name();
        $source = Source::firstOrCreate(['url' => $snapshot['source']], ['name' => 'Каталог · '.$name]);
        $merchantId = DB::table('merchants')->where('slug', $shop)->value('id')
            ?? DB::table('merchants')->insertGetId(['slug' => $shop, 'name' => $name, 'url' => $snapshot['source'], 'is_published' => true]);
        DB::table('merchants')->where('id', $merchantId)->update(['snapshot_date' => $snapshot['date']]);

        foreach ($snapshot['fees'] ?? [] as $method => $percent) {
            $this->history->record('merchant_payment_methods', [
                'merchant_id' => $merchantId, 'method' => $method, 'currency' => 'RUB',
            ], [
                'source_id' => $source->id, 'fee_bps' => (int) ($percent * ($method === 'crypto' ? -100 : 100)), 'is_estimate' => 1,
            ]);
        }

        $offers = DB::table('merchant_offers')->where('merchant_id', $merchantId);
        $ids = (clone $offers)->pluck('id', 'offer_key');
        $offers->update(['is_published' => false, 'available' => false, 'stock' => null]);
        foreach ($snapshot['items'] as $position => $item) {
            $key = $item['variant'] ?? $item['slug'];
            $duration = $item['months'] ?? $item['days'] ?? null;
            $available = $item['quote'] !== null;
            if ($duration !== null && (! is_int($duration) || $duration <= 0)) {
                throw new UnexpectedValueException("Проверьте срок предложения {$key}.");
            }
            if (isset($item['stock']) && ($item['stock'] > 0) !== $available) {
                throw new UnexpectedValueException("Остаток и доступность предложения {$key} не совпадают.");
            }
            if ($item['kycIncluded'] && ! in_array($item['access'], [OfferType::Account->value, OfferType::AccountWithSubscription->value], true)) {
                throw new UnexpectedValueException("KYC можно включить только в предложение с аккаунтом ({$key}).");
            }

            $attributes = [
                'merchant_id' => $merchantId, 'offer_key' => $key, 'slug' => $item['slug'], 'sort_order' => $position,
                'title' => $item['title'], 'url' => $item['source'] ?? $snapshot['source'],
                'access_type' => $item['access'], 'requirement' => $item['requirement'] ?? null,
                'kyc_country' => $item['access'] === OfferType::Kyc->value && preg_match('/\b(Сербия|Узбекистан)$/u', $item['title'], $country) ? $country[1] : null,
                'includes_kyc' => $item['kycIncluded'], 'stock' => $item['stock'] ?? null,
                'duration_count' => $duration,
                'duration_unit' => isset($item['months']) ? 'month' : (isset($item['days']) ? 'day' : null),
                'available' => $available, 'is_published' => true,
                'source_id' => $source->id, 'checked_at' => now(),
                'details' => json_encode($item, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ];
            $id = $ids->pull($key);
            if ($id === null) {
                $id = DB::table('merchant_offers')->insertGetId($attributes);
            } else {
                DB::table('merchant_offers')->where('id', $id)->update($attributes);
            }
            $prices = $merchant->prices($item);
            $this->history->close(DB::table('merchant_offer_prices')->where('offer_id', $id)
                ->whereNotIn('method', array_keys($prices)));
            foreach ($prices as $method => $amount) {
                $this->history->record('merchant_offer_prices', [
                    'offer_id' => $id, 'method' => $method, 'currency' => 'RUB',
                ], ['amount_minor' => $amount, 'source_id' => $source->id]);
            }
        }
        $this->history->close(DB::table('merchant_offer_prices')->whereIn('offer_id', $ids->values()));
        $this->links->relink($merchantId);
    }
}
