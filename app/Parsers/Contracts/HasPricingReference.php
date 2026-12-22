<?php

declare(strict_types=1);

namespace App\Parsers\Contracts;

use App\Domains\Services\Data\PlanData;
use App\Domains\SnapshotData;

/**
 * @template TInput of array<string,mixed>|PlanData
 * @template TOutput of array<string,mixed>|PlanData
 */
interface HasPricingReference extends Parser
{
    public const string REFERENCE_ACCEPT = 'text/markdown';

    public function referenceUrl(): string;

    /**
     * @param  SnapshotData<array<string,TInput>>  $result
     * @return SnapshotData<array<string,TOutput>>
     */
    public function applyReference(SnapshotData $result, string $reference): SnapshotData;
}
