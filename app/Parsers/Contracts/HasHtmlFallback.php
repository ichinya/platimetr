<?php

declare(strict_types=1);

namespace App\Parsers\Contracts;

use App\Domains\Services\Data\PlanData;
use App\Domains\SnapshotData;

interface HasHtmlFallback extends Parser
{
    public function fallbackUrl(): string;

    /** @return SnapshotData<array<string, PlanData>> */
    public function parseFallback(string $html): SnapshotData;
}
