<?php

declare(strict_types=1);

namespace App\Parsers\Contracts;

use App\Domains\Services\Data\PlanData;
use App\Domains\SnapshotData;
use App\Parsers\Support\SourceDownloader;

/** @template TRecord of array<string,mixed>|PlanData */
interface HasSourceComparison extends Parser
{
    /** @return non-empty-array<string,string> */
    public function sourcePairs(): array;

    /**
     * @param  SnapshotData<array<string,TRecord>>  $result
     * @return SnapshotData<array<string,TRecord>>
     */
    public function compareSources(SnapshotData $result, SourceDownloader $downloader): SnapshotData;
}
