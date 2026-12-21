<?php

declare(strict_types=1);

namespace App\Parsers\Contracts;

use App\Domains\Services\Data\PlanData;

/**
 * @template TInput of array<string,mixed>|PlanData
 * @template TOutput of array<string,mixed>|PlanData
 */
interface HasPricingReference extends Parser
{
    public const string REFERENCE_ACCEPT = 'text/markdown';

    public function referenceUrl(): string;

    /**
     * @param  array<string,TInput>  $records
     * @return array<string,TOutput>
     */
    public function applyReference(array $records, string $reference): array;
}
