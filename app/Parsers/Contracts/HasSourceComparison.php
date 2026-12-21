<?php

declare(strict_types=1);

namespace App\Parsers\Contracts;

use App\Parsers\Support\SourceDownloader;

interface HasSourceComparison extends Parser
{
    /**
     * @param  array<string, array<string, mixed>>  $records
     * @return array<string, array<string, mixed>>
     */
    public function compareSources(array $records, SourceDownloader $downloader): array;
}
