<?php

declare(strict_types=1);

namespace App\Parsers\Contracts;

interface LocalParser extends Parser
{
    public function localSnapshot(): string;

    /** @return array<string,array<string,mixed>> */
    public function parseLocal(?string $snapshot, string $origin): array;
}
