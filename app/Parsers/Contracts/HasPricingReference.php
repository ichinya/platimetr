<?php

declare(strict_types=1);

namespace App\Parsers\Contracts;

interface HasPricingReference extends Parser
{
    public const string REFERENCE_ACCEPT = 'text/markdown';

    public function referenceUrl(): string;

    /**
     * @param  array<string, array<string, mixed>>  $records
     * @return array<string, array<string, mixed>>
     */
    public function applyReference(array $records, string $reference): array;
}
