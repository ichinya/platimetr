<?php

declare(strict_types=1);

namespace App\Domains\Cards\Data;

/**
 * @phpstan-type Snapshot array{checked_on:string,source_url:string,reference_url:?string,terms:array<string,array<string,mixed>>}
 */
final readonly class CardUpdateData
{
    /**
     * @param  Snapshot|null  $tariffs
     * @param  Snapshot|null  $rules
     */
    public function __construct(
        public ?array $tariffs = null,
        public ?array $rules = null,
    ) {}
}
