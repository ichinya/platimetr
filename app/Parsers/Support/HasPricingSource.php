<?php

declare(strict_types=1);

namespace App\Parsers\Support;

use Illuminate\Support\Str;

trait HasPricingSource
{
    protected const string SERVICE = '';

    public const string SOURCE = '';

    public function productSlug(): string
    {
        return Str::slug(static::SERVICE);
    }

    public function key(): string
    {
        return $this->productSlug().'.pricing';
    }

    public function name(): string
    {
        return 'Тарифы '.static::SERVICE;
    }

    public function sourceUrl(): string
    {
        return static::SOURCE;
    }

    public function catalogSource(): array
    {
        return ['name' => 'Официальные тарифы '.static::SERVICE, 'url' => $this->sourceUrl()];
    }
}
