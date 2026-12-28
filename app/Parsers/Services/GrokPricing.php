<?php

declare(strict_types=1);

namespace App\Parsers\Services;

use App\Parsers\Support\ServicePricing;

final class GrokPricing extends ServicePricing
{
    public const string SOURCE = 'https://docs.grok.com/x-subscription/pricing';

    protected const string SERVICE = 'Grok';

    protected const array PLANS = ['Plus', 'Premium', 'Super', 'Ultra'];

    protected const bool FREE = true;

    protected const bool YEARLY = true;

    protected function prices(string $snapshot): iterable
    {
        yield from $this->tablePrices($this->document($snapshot), 'Monthly', 'Annual');
    }
}
