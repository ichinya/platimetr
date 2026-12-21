<?php

declare(strict_types=1);

namespace App\Parsers\Contracts;

use App\Domains\Services\Data\PlanData;

interface HasHtmlFallback extends Parser
{
    public function fallbackUrl(): string;

    /** @return array<string, PlanData> */
    public function parseFallback(string $html): array;
}
