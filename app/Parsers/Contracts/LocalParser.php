<?php

declare(strict_types=1);

namespace App\Parsers\Contracts;

use App\Domains\Services\Data\PlanData;
use App\Domains\SnapshotData;

interface LocalParser extends Parser
{
    public function localSnapshot(): string;

    /** @return SnapshotData<array<string,array<string,mixed>|PlanData>> */
    public function parseLocal(?string $snapshot, string $origin): SnapshotData;
}
