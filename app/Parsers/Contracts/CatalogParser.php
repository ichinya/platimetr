<?php

declare(strict_types=1);

namespace App\Parsers\Contracts;

interface CatalogParser extends Parser
{
    /** @return array{name: string, url: string} */
    public function catalogSource(): array;

    public function catalogPlanName(string $variant): string;
}
