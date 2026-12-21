<?php

declare(strict_types=1);

namespace App\Domains\Merchants;

use App\Models\Source;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

/** @phpstan-import-type Offer from \App\Domains\Merchants\MerchantContract */
final class OfferPublication
{
    public function __construct(private readonly int $merchantId, private readonly Source $source, private readonly string $url) {}

    /** @param Offer $item */
    public function save(?int $id, string $key, int $position, array $item): int
    {
        $duration = $this->duration($item['months'] ?? $item['days'] ?? null, $key);
        $available = $item['quote'] !== null;
        if (isset($item['stock']) && ($item['stock'] > 0) !== $available) {
            throw new UnexpectedValueException("Остаток и доступность предложения {$key} не совпадают.");
        }
        if ($item['kycIncluded'] && ! in_array($item['access'], [OfferType::Account->value, OfferType::AccountWithSubscription->value], true)) {
            throw new UnexpectedValueException("KYC можно включить только в предложение с аккаунтом ({$key}).");
        }

        $attributes = [
            'merchant_id' => $this->merchantId, 'offer_key' => $key, 'slug' => $item['slug'], 'sort_order' => $position,
            'title' => $item['title'], 'url' => $item['source'] ?? $this->url,
            'access_type' => $item['access'], 'requirement' => $item['requirement'] ?? null,
            'kyc_country' => $item['access'] === OfferType::Kyc->value && preg_match('/\b(Сербия|Узбекистан)$/u', $item['title'], $country) ? $country[1] : null,
            'includes_kyc' => $item['kycIncluded'], 'stock' => $item['stock'] ?? null,
            'duration_count' => $duration,
            'duration_unit' => match (true) {
                isset($item['months']) => 'month',
                isset($item['days']) => 'day',
                default => null,
            },
            'available' => $available, 'is_published' => true,
            'source_id' => $this->source->id, 'checked_at' => now(),
            'details' => json_encode($item, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ];
        if ($id === null) {
            return DB::table('merchant_offers')->insertGetId($attributes);
        }
        DB::table('merchant_offers')->where('id', $id)->update($attributes);

        return $id;
    }

    private function duration(mixed $duration, string $key): ?int
    {
        if ($duration !== null && (! is_int($duration) || $duration <= 0)) {
            throw new UnexpectedValueException("Проверьте срок предложения {$key}.");
        }

        return $duration;
    }
}
