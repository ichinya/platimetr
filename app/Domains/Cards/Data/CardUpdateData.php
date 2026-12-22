<?php

declare(strict_types=1);

namespace App\Domains\Cards\Data;

/**
 * @phpstan-type Snapshot array{checked_on:string,source_url:string,reference_url:?string,terms:array<string,array<string,mixed>>}
 * @phpstan-type Rates array<string,array{effective_on:string,rub_ten_thousandths:int,nominal:int}>
 */
final readonly class CardUpdateData
{
    /**
     * @param  Snapshot|null  $tariffs
     * @param  Snapshot|null  $rules
     * @param  Rates  $rates
     */
    public function __construct(
        public ?array $tariffs = null,
        public ?array $rules = null,
        public array $rates = [],
    ) {}
}
