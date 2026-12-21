<?php

declare(strict_types=1);

namespace App\Parsers\Services;

use App\Parsers\Support\StructuredPricing;

final class OpenCodePricing extends StructuredPricing
{
    public const string SOURCE = 'https://opencode.ai/console/go';

    protected const string SERVICE = 'OpenCode';

    protected const array PLANS = ['Go', 'Go Plus'];

    protected function identify(string $name): ?array
    {
        return match ($name) {
            'OpenCode Go' => ['Go', 'month'],
            'OpenCode Go Plus' => ['Go Plus', 'month'],
            default => null,
        };
    }
}
