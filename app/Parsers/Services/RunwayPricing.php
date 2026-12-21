<?php

declare(strict_types=1);

namespace App\Parsers\Services;

use App\Parsers\Support\StructuredPricing;

final class RunwayPricing extends StructuredPricing
{
    public const string SOURCE = 'https://runway.com/pricing';

    protected const string SERVICE = 'Runway';

    protected const array PLANS = ['Standard', 'Pro', 'Max'];

    protected const bool FREE = true;

    protected const bool YEARLY = true;

    protected function identify(string $name): ?array
    {
        if ($name === 'Runway Free') {
            return ['Free', 'free'];
        }
        if (preg_match('/^Runway (Standard|Pro|Max), billed (monthly|yearly)$/D', $name, $parts)) {
            return [$parts[1], $parts[2] === 'yearly' ? 'year' : 'month'];
        }

        return null;
    }
}
