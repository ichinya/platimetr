<?php

declare(strict_types=1);

namespace App\Parsers\Contracts;

use App\Domains\Services\Data\PlanData;
use App\Domains\SnapshotData;

interface Parser
{
    public const string ACCEPT = 'application/json';

    /** Stable identifier for the entire check history. */
    public function key(): string;

    public function name(): string;

    public function productSlug(): string;

    public function sourceUrl(): string;

    /**
     * Return provider data without timestamps or request metadata. Use stable keys when serializing records.
     *
     * @return SnapshotData<array<string,array<string,mixed>|PlanData>>
     */
    public function parse(string $snapshot): SnapshotData;
}
