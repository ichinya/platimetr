<?php

declare(strict_types=1);

namespace App\Domains\Merchants;

use Illuminate\Support\Arr;
use Illuminate\Support\Str;

abstract class MerchantProvider implements MerchantContract
{
    public static function slug(): string
    {
        return Str::kebab(class_basename(static::class));
    }

    public function metadata(): array
    {
        return [];
    }

    public function prices(array $item): array
    {
        return array_filter(Arr::only($item['quote'] ?? [], ['sbp', 'card', 'crypto']));
    }
}
