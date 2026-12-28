<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Read projection. Only PriceHistory writes or closes a price.
 *
 * @property string $currency
 * @property int|null $amount_minor
 * @property string $price_type
 * @property string $channel
 * @property int $source_id
 * @property-read Source $source
 * @property Carbon|null $verified_on
 */
final class PlanPrice extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['verified_on' => 'date'];
    }

    /** @return BelongsTo<Source, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }
}
