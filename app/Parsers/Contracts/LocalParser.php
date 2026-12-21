<?php

declare(strict_types=1);

namespace App\Parsers\Contracts;

use App\Domains\Services\Data\PlanData;

interface LocalParser extends Parser
{
    public function localSnapshot(): string;

    /** @return array<string,array<string,mixed>>|array<string,PlanData> */
    public function parseLocal(?string $snapshot, string $origin): array;
}
