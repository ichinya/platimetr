<?php

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use UnexpectedValueException;

/** @property-read string $mark */
#[Fillable(['name', 'slug', 'aliases', 'sort_order', 'is_published'])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(static function (self $product): void {
            if (blank($product->slug)) {
                throw new UnexpectedValueException('Укажите слаг сервиса.');
            }
        });
    }

    /** @return list<string> */
    public static function reservedSlugs(): array
    {
        return ['find', 'tools', 'cards', 'shops', 'services', 'providers', 'up', 'storage', 'build', 'custom', (string) config('moonshine.prefix')];
    }

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
        ];
    }

    /** @return HasMany<ProductPlan, $this> */
    public function plans(): HasMany
    {
        return $this->hasMany(ProductPlan::class);
    }

    protected function mark(): Attribute
    {
        return Attribute::get(fn (): string => match ($this->slug) {
            'suno' => '♫',
            'claude' => '✳',
            'chatgpt' => 'G',
            default => mb_strtoupper(mb_substr($this->name, 0, 1)),
        });
    }
}
