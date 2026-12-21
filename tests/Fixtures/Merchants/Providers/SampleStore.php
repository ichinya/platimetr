<?php

declare(strict_types=1);

namespace Tests\Fixtures\Merchants\Providers;

use App\Domains\Merchants\MerchantProvider;
use App\Domains\Merchants\OfferType;

final class SampleStore extends MerchantProvider
{
    public function name(bool $genitive = false): string
    {
        return 'Sample Store';
    }

    public function snapshot(): array
    {
        return [
            'date' => '20.12.2026',
            'source' => 'https://store.example/shop',
            'items' => [[
                'slug' => 'kling-standard',
                'title' => 'Kling Standard',
                'category' => 'Kling',
                'service' => 'kling',
                'plan' => 'Standard',
                'access' => OfferType::Own->value,
                'format' => OfferType::Own->label(),
                'kycIncluded' => false,
                'available' => true,
                'days' => 30,
                'priceKop' => 123_000,
                'quote' => ['sbp' => 123_000],
            ]],
        ];
    }
}
