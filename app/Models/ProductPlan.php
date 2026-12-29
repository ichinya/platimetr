<?php

namespace App\Models;

use App\Domains\Pricing\PriceHistory;
use App\Domains\Pricing\PriceValues;
use App\Domains\Services\PlanSlug;
use Database\Factories\ProductPlanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use UnexpectedValueException;

/**
 * @property-read Product $product
 * @property-read Source $source
 * @property-read Collection<int,PlanPrice> $currentPrices
 * @property int|null $price_cents
 * @property-read string $price_type
 * @property-read string|null $legacy_name
 * @property string|null $price_usd
 * @property array<string, int>|null $regional_prices
 */
#[Fillable(['name', 'product_id', 'source_id', 'price_cents', 'price_usd', 'period', 'note', 'verified_on', 'is_published'])]
class ProductPlan extends Model
{
    /** @use HasFactory<ProductPlanFactory> */
    use HasFactory;

    protected $table = 'plan_terms';

    protected $attributes = ['channel' => 'manual'];

    protected $with = ['currentPrices'];

    /** @var array<string,?int> */
    private array $pendingPrices = [];

    /** @var array<string,int>|null */
    private ?array $pendingRegionalPrices = null;

    private bool $manualPrice = false;

    private bool $restoreFeed = false;

    public function usdPrice(): ?PlanPrice
    {
        return $this->currentPrices->firstWhere('currency', 'USD');
    }

    public function setUseFeedPriceAttribute(bool $value): void
    {
        $this->restoreFeed = $value;
    }

    /** @return HasMany<PlanPrice, $this> */
    public function currentPrices(): HasMany
    {
        return $this->hasMany(PlanPrice::class, 'term_id')
            ->whereIn('id', PriceHistory::currentPlanPrices()->where('market', '*')->select('price.id'))
            ->orderBy('currency');
    }

    /**
     * @return Builder<ProductPlan>
     */
    public static function published(Relation $plans): Builder
    {
        /** @var Builder<ProductPlan> $query */
        $query = $plans->getQuery();

        $legacy = DB::table('plan_aliases')->whereColumn('plan_aliases.plan_id', 'plan_terms.plan_id')
            ->where('kind', 'legacy')->orderBy('alias_key')->limit(1)->select('alias');

        return $query->join('product_plans as plan', 'plan.id', '=', 'plan_terms.plan_id')
            ->where('plan_terms.is_published', true)->where('plan.is_published', true)
            ->select('plan_terms.*')->selectSub($legacy, 'legacy_name')
            ->orderBy('plan.sort_order')->orderBy('plan_terms.id');
    }

    public function save(array $options = []): bool
    {
        return DB::transaction(function () use ($options): bool {
            /** @var string|null $previous */
            $previous = $this->exists ? $this->getRawOriginal('channel') : null;
            $creating = ! $this->exists;
            if ($creating) {
                $this->pendingPrices += ['USD' => null];
            }
            $history = app(PriceHistory::class);
            $changed = match (true) {
                $previous === 'feed' && ($this->manualPrice || $this->restoreFeed) => $this->saveManualPrice($history),
                ! $creating && ($this->pendingPrices !== [] || $this->pendingRegionalPrices !== null) => $this->writePrices($history, $previous),
                default => false,
            };
            $this->prepareTerm();
            if ($changed) {
                $this->updated_at = now();
            }
            if (! parent::save($options)) {
                return false;
            }

            if ($creating) {
                $this->writePrices($history, null);
            }
            $this->manualPrice = false;
            $this->restoreFeed = false;

            return true;
        });
    }

    private function writePrices(PriceHistory $history, ?string $previous): bool
    {
        $changed = $history->plan($this, $this->pendingPrices, $this->pendingRegionalPrices, $previous);
        $this->pendingPrices = [];
        $this->pendingRegionalPrices = null;
        $this->unsetRelation('currentPrices');

        return $changed;
    }

    /** The editor submits the displayed USD amount. The parser owns the term's source and verification date. */
    private function saveManualPrice(PriceHistory $history): bool
    {
        $price = $this->usdPrice();
        $key = ['term_id' => $this->id, 'market' => '*', 'channel' => 'manual'];
        $values = [
            'amount_minor' => $this->price_cents,
            'source_id' => (int) $this->source_id,
            'verified_on' => $this->verified_on?->toDateString(),
        ];
        $metadataEdited = $this->isDirty(['source_id', 'verified_on']);
        $this->source_id = (int) $this->getRawOriginal('source_id');
        /** @var string|null $verified */
        $verified = $this->getRawOriginal('verified_on');
        $this->verified_on = $verified;
        $this->unsetRelation('source');
        $this->pendingPrices = [];
        $this->pendingRegionalPrices = null;
        $this->unsetRelation('currentPrices');
        if ($this->restoreFeed) {
            return $history->close(DB::table('plan_prices')->where($key));
        }
        if ($price !== null && $price->amount_minor === $values['amount_minor']
            && (! $metadataEdited || ($price->source_id === $values['source_id'] && $price->verified_on?->toDateString() === $values['verified_on']))) {
            return false;
        }

        if ($values['amount_minor'] === null || $values['amount_minor'] === 0) {
            $history->close(DB::table('plan_prices')->where($key)->where('currency', '!=', 'USD'));
        }

        return $history->record('plan_prices', $key + ['currency' => 'USD'], $values);
    }

    private function prepareTerm(): void
    {
        $duration = PlanSlug::durationSlug(mb_strtolower(trim($this->period)));
        $this->months = match (true) {
            $this->price_type !== 'fixed' => 0,
            (bool) preg_match('/^\d+y$/D', $duration) => 12 * (int) $duration,
            (bool) preg_match('/^\d+m$/D', $duration) => (int) $duration,
            default => 1,
        };
        if ($this->price_type === 'fixed' && $this->months < 1) {
            throw new UnexpectedValueException("Срок платного тарифа {$this->name} должен быть положительным.");
        }

        if (! $this->slug || ($this->exists && $this->isDirty(['period', 'product_id']))) {
            $this->slug = self::availableSlug($this->product_id, $this->name, $this->period, $this->id);
        }

        $slug = PlanSlug::validate($this->slug, $duration, $this->months, $this->name);

        $name = Str::chopEnd($this->name, ' ('.$this->period.')');
        $key = ['product_id' => $this->product_id, 'slug' => $slug];
        $this->plan_id = (int) (DB::table('product_plans')->where($key)->value('id')
            ?? DB::table('product_plans')->insertGetId($key + [
                'name' => $name, 'is_published' => true, 'created_at' => now(), 'updated_at' => now(),
            ]));
        if ($this->exists && $this->isDirty('name') && $this->months <= 1) {
            DB::table('product_plans')->where('id', $this->plan_id)->update(['name' => $name, 'updated_at' => now()]);
        }
    }

    public static function availableSlug(int $productId, string $name, string $period, ?int $except = null): string
    {
        [$base, $ending] = PlanSlug::slugParts($name, $period);
        $slug = $base.$ending;
        $index = 2;
        while (self::where('product_id', $productId)->where('slug', $slug)->when($except, static fn (Builder $query): Builder => $query->whereKeyNot($except))->exists()) {
            $slug = $base.'-'.$index++.$ending;
        }

        return $slug;
    }

    public static function catalogSlug(string $name, string $period): string
    {
        return implode('', PlanSlug::slugParts($name, $period));
    }

    public function billingMonths(): int
    {
        if ($this->months !== 1) {
            return $this->months;
        }

        $period = mb_strtolower(trim($this->period));

        return $period !== 'бессрочно' && PlanSlug::durationSlug($period) === '' ? 1 : 0;
    }

    public function getPriceCentsAttribute(): ?int
    {
        return array_key_exists('USD', $this->pendingPrices)
            ? $this->pendingPrices['USD'] : $this->usdPrice()?->amount_minor;
    }

    /** Updates the term's own channel, including when replaying a parser snapshot. */
    public function setPriceCentsAttribute(?int $cents): void
    {
        $this->manualPrice = false;
        $this->pendingPrices['USD'] = $cents;
    }

    public function setManualPriceCents(?int $cents): void
    {
        $this->price_cents = $cents;
        $this->manualPrice = true;
    }

    public function getPriceTypeAttribute(): string
    {
        if (! array_key_exists('USD', $this->pendingPrices)) {
            return $this->usdPrice()->price_type ?? 'topup';
        }

        return match ($this->pendingPrices['USD']) {
            null => 'topup',
            0 => 'free',
            default => 'fixed',
        };
    }

    /** @return array<string,int>|null */
    public function getRegionalPricesAttribute(): ?array
    {
        if ($this->price_type !== 'fixed') {
            return null;
        }
        /** @var array<string,int> $prices */
        $prices = $this->pendingRegionalPrices ?? $this->currentPrices->where('channel', $this->usdPrice()?->channel)
            ->where('currency', '!=', 'USD')->pluck('amount_minor', 'currency')->all();

        return $prices ?: null;
    }

    /** @param array<string,int>|null $prices */
    public function setRegionalPricesAttribute(?array $prices): void
    {
        $this->pendingRegionalPrices = $prices ?? [];
    }

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'verified_on' => 'date',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<Source, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    protected function syncMode(): Attribute
    {
        return Attribute::make(get: fn (): string => ($this->usdPrice()->channel ?? $this->channel) === 'feed' ? 'Парсер' : 'Вручную');
    }

    protected function priceUsd(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->price_cents === null
                ? null
                : sprintf('%d.%02d', intdiv($this->price_cents, 100), $this->price_cents % 100),
            set: function (?string $value): array {
                $this->setManualPriceCents(PriceValues::usdCents($value));

                return [];
            }
        );
    }
}
