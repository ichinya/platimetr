<?php

declare(strict_types=1);

namespace Tests\Fixtures\Merchants\Providers;

use App\Domains\Merchants\Data\OfferData;
use App\Domains\Merchants\Data\OfferTermsData;
use App\Domains\Merchants\MerchantProvider;
use App\Domains\Merchants\OfferType;

final class SampleStore extends MerchantProvider
{
    public function name(): string
    {
        return 'Sample Store';
    }

    public function snapshot(): array
    {
        return [
            'date' => '20.12.2026',
            'source' => 'https://store.example/shop',
            'items' => [new OfferData(
                slug: 'kling-standard',
                title: 'Kling Standard',
                category: 'Kling',
                service: 'kling',
                plan: 'Standard',
                access: OfferType::Own,
                terms: new OfferTermsData(
                    kycIncluded: false,
                    days: 30,
                    priceKop: 123_000,
                    quote: ['sbp' => 123_000],
                ),
                details: ['available' => true],
            )],
        ];
    }
}
