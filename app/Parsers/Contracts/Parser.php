<?php

declare(strict_types=1);

namespace App\Parsers\Contracts;

use App\Domains\Services\Data\PlanData;

interface Parser
{
    public const string ACCEPT = 'application/json';

    /** Stable identifier for the entire check history. */
    public function key(): string;

    public function name(): string;

    public function productSlug(): string;

    public function sourceUrl(): string;

    /**
     * Return normalized records indexed by stable keys. Exclude timestamps and request metadata.
     *
     * @return array<string, array<string, mixed>>|array<string,PlanData>
     */
    public function parse(string $snapshot): array;
}
