<?php

declare(strict_types=1);

namespace App\Domains\Merchants;

use App\Domains\Pricing\PriceHistory;
use App\Models\Source;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** @phpstan-import-type Offer from \App\Domains\Merchants\MerchantContract */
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

    /** @param array{date:?string,source:string,items:list<Offer>,fees?:array<string,int|float>,...} $snapshot */
    private function publish(MerchantContract $merchant, array $snapshot): void
    {
        $shop = $merchant::slug();
        $name = $merchant->name();
        $source = Source::firstOrCreate(['url' => $snapshot['source']], ['name' => 'Каталог · '.$name]);
        /** @var int $merchantId */
        $merchantId = DB::table('merchants')->where('slug', $shop)->value('id')
            ?? DB::table('merchants')->insertGetId(['slug' => $shop, 'name' => $name, 'url' => $snapshot['source'], 'is_published' => true]);
        DB::table('merchants')->where('id', $merchantId)->update(['snapshot_date' => $snapshot['date']]);

        foreach ($snapshot['fees'] ?? [] as $method => $percent) {
            $this->history->record('merchant_payment_methods', [
                'merchant_id' => $merchantId, 'method' => $method, 'currency' => 'RUB',
            ], [
                'source_id' => $source->id, 'fee_bps' => (int) round($percent * ($method === 'crypto' ? -100 : 100)), 'is_estimate' => 1,
            ]);
        }

        $offers = DB::table('merchant_offers')->where('merchant_id', $merchantId);
        /** @var Collection<string,int> $ids */
        $ids = (clone $offers)->pluck('id', 'offer_key');
        $offers->update(['is_published' => false, 'available' => false, 'stock' => null]);
        $publication = new OfferPublication($merchantId, $source, $snapshot['source']);
        foreach ($snapshot['items'] as $position => $item) {
            $key = $item['variant'] ?? $item['slug'];
            $id = $publication->save($ids->pull($key), $key, $position, $item);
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
