<?php

declare(strict_types=1);

namespace App\Parsers\Services;

use App\Parsers\Support\ManualPricing;

final class PerplexityPricing extends ManualPricing
{
    public const string SOURCE = 'https://www.perplexity.ai/pro';

    public const string VERIFIED_ON = '2026-12-20';

    protected const string SERVICE = 'Perplexity';

    protected const array PLANS = [
        'standard' => ['name' => 'Standard', 'period' => 'бессрочно', 'price_cents' => 0],
        'pro' => ['name' => 'Pro', 'period' => 'месяц', 'price_cents' => 2_000],
        'pro-1y' => ['name' => 'Pro (год)', 'period' => 'год', 'price_cents' => 20_000],
        'max' => ['name' => 'Max', 'period' => 'месяц', 'price_cents' => 20_000],
        'max-1y' => ['name' => 'Max (год)', 'period' => 'год', 'price_cents' => 200_000],
    ];
}
