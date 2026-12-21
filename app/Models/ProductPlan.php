<?php

namespace App\Models;

use App\Domains\Merchants\MerchantService;
use App\Domains\Pricing\PriceHistory;
use App\Domains\Services\Kimi;
use Database\Factories\ProductPlanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use UnexpectedValueException;

#[Fillable(['name', 'product_id', 'source_id', 'price_cents', 'price_usd', 'period', 'note', 'verified_on', 'is_published'])]
class ProductPlan extends Model
{
    /** @use HasFactory<ProductPlanFactory> */
    use HasFactory;

    protected $table = 'plan_terms';

    protected $attributes = ['channel' => 'manual'];

    public function save(array $options = []): bool
    {
        return DB::transaction(function () use ($options): bool {
            $this->prepareTerm();
            if (! parent::save($options)) {
                return false;
            }

            app(PriceHistory::class)->plan($this);

            return true;
        });
    }

    private function prepareTerm(): void
    {
        $this->price_type = match ($this->price_cents) {
            null => 'topup',
            0 => 'free',
            default => 'fixed',
        };
        $duration = self::durationSlug(mb_strtolower(trim($this->period)));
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

        $slug = $duration === '' ? $this->slug : Str::chopEnd($this->slug, '-'.$duration);
        if (trim($slug) === '' || self::reservedSlug($this->slug)
            || ($this->months > 1 && ! str_ends_with($this->slug, '-'.$duration))) {
            throw new UnexpectedValueException("Проверьте слаг тарифа {$this->name} и срок подписки.");
        }

        $name = Str::chopEnd($this->name, ' ('.$this->period.')');
        $key = ['product_id' => $this->product_id, 'slug' => $slug];
        $this->plan_id = DB::table('product_plans')->where($key)->value('id')
            ?? DB::table('product_plans')->insertGetId($key + [
                'name' => $name, 'is_published' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        if ($this->exists && $this->isDirty('name') && $this->months <= 1) {
            DB::table('product_plans')->where('id', $this->plan_id)->update(['name' => $name, 'updated_at' => now()]);
        }
    }

    public static function availableSlug(int $productId, string $name, string $period, ?int $except = null): string
    {
        [$base, $ending] = self::slugParts($name, $period);
        $slug = $base.$ending;
        $index = 2;
        while (self::where('product_id', $productId)->where('slug', $slug)->when($except, fn (Builder $query): Builder => $query->whereKeyNot($except))->exists()) {
            $slug = $base.'-'.$index++.$ending;
        }

        return $slug;
    }

    public static function catalogSlug(string $name, string $period): string
    {
        return implode('', self::slugParts($name, $period));
    }

    public function legacyName(string $service): ?string
    {
        return $service === 'kimi' ? (Kimi::LEGACY_NAMES[Str::chopEnd($this->name, ' (год)')] ?? null) : null;
    }

    /** @return array{string, string} */
    private static function slugParts(string $name, string $period): array
    {
        $period = mb_strtolower(trim($period));
        $duration = self::durationSlug($period);
        $title = Str::chopEnd(mb_strtolower(trim($name)), ' ('.$period.')');
        $base = Str::slug(str_replace(['×', '+'], ['x', ' plus '], $title), '-', 'ru') ?: 'plan';
        $base = rtrim(substr($base, 0, 130), '-');
        if ($duration === '' && self::reservedSlug($base)) {
            $base .= '-plan';
        }
        $ending = $duration === '' ? '' : '-'.rtrim(substr($duration, 0, 50), '-');

        return [$base, $ending];
    }

    private static function reservedSlug(string $slug): bool
    {
        return MerchantService::tryFrom($slug) !== null || str_ends_with($slug, '-1m');
    }

    private static function durationSlug(string $period): string
    {
        if (preg_match('/^([1-9]\d{0,3})\s*(мес\.?|месяц(?:а|ев)?|m|год(?:а)?|лет|y)$/uD', $period, $parts)) {
            $months = (int) $parts[1] * (in_array($parts[2], ['год', 'года', 'лет', 'y'], true) ? 12 : 1);

            return match (true) {
                $months === 1 => '',
                $months % 12 === 0 => intdiv($months, 12).'y',
                default => $months.'m',
            };
        }

        return match ($period) {
            'месяц', 'календарный месяц', 'бессрочно' => '',
            'год' => '1y',
            default => Str::slug($period, '-', 'ru'),
        };
    }

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'price_cents' => 'integer',
            'regional_prices' => 'array',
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
        return Attribute::make(get: fn (): string => $this->channel === 'feed' ? 'Парсер' : 'Вручную');
    }

    protected function priceUsd(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->price_cents === null
                ? null
                : sprintf('%d.%02d', intdiv($this->price_cents, 100), $this->price_cents % 100),
            set: static function (?string $value): array {
                if ($value === null || $value === '') {
                    return ['price_cents' => null];
                }

                if (! preg_match('/^(\d+)(?:[.,](\d{1,2}))?$/D', $value, $parts)) {
                    throw new InvalidArgumentException('Укажите цену в долларах с точностью до цента.');
                }

                return ['price_cents' => (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0')];
            }
        );
    }
}
