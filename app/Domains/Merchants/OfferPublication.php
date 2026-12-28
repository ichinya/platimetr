<?php

declare(strict_types=1);

namespace App\Domains\Merchants;

use App\Domains\Merchants\Data\OfferData;
use App\Models\Source;
use Illuminate\Support\Facades\DB;

final class OfferPublication
{
    public function __construct(private readonly int $merchantId, private readonly Source $source, private readonly string $url) {}

    /** @param array<string,int> $prices */
    public function save(?int $id, int $position, OfferData $item, array $prices): int
    {
        $terms = $item->terms;
        $attributes = [
            'merchant_id' => $this->merchantId, 'offer_key' => $item->key(), 'slug' => $item->slug, 'sort_order' => $position,
            'title' => $item->title, 'url' => $terms->source ?? $this->url,
            'access_type' => $item->access->value, 'requirement' => $terms->requirement,
            'kyc_country' => $item->access === OfferType::Kyc && preg_match('/\b(Сербия|Узбекистан)$/u', $item->title, $country) ? $country[1] : null,
            'includes_kyc' => $terms->kycIncluded, 'stock' => $terms->stock,
            'duration_count' => $terms->months ?? $terms->days,
            'duration_unit' => match (true) {
                $terms->months !== null => 'month',
                $terms->days !== null => 'day',
                default => null,
            },
            'available' => $terms->quote !== null, 'is_published' => true,
            'source_id' => $this->source->id, 'checked_at' => now(),
            'details' => json_encode(StoredOffer::details($item->toArray(), $prices), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ];
        if ($id === null) {
            return DB::table('merchant_offers')->insertGetId($attributes);
        }
        DB::table('merchant_offers')->where('id', $id)->update($attributes);

        return $id;
    }
}
