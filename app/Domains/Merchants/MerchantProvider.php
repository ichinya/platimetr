<?php

declare(strict_types=1);

namespace App\Domains\Merchants;

use App\Domains\Merchants\Data\OfferData;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

abstract class MerchantProvider implements MerchantContract
{
    public static function slug(): string
    {
        return Str::kebab(class_basename(static::class));
    }

    public function genitiveName(): string
    {
        return $this->name();
    }

    public function metadata(): array
    {
        return [];
    }

    public function paymentMethods(): array
    {
        return [];
    }

    public function prices(OfferData $item): array
    {
        /** @var array<string,int> */
        return array_filter(Arr::only($item->terms->quote ?? [], ['sbp', 'card', 'crypto']), is_int(...));
    }
}
